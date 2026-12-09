<?php

namespace App\Services\Finance;

use App\Enums\ServiceOrderStatus;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\FinancialEntry;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Notifications\OutboxRecorder;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FinancialService
{
    public const METHODS = ['cash' => 'Dinheiro', 'pix' => 'PIX', 'debit_card' => 'Cartão de débito', 'credit_card' => 'Cartão de crédito', 'bank_transfer' => 'Transferência bancária', 'bank_slip' => 'Boleto', 'other' => 'Outros'];

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['finance' => $message]);
        }
    }

    private function hash(User $actor, string $action, array $data): string
    {
        unset($data['receipt']);
        ksort($data);

        return hash('sha256', json_encode([$actor->id, $action, $data], JSON_THROW_ON_ERROR));
    }

    public function history(FinancialAccount $account, User $actor, string $event, string $description, ?FinancialEntry $entry = null): void
    {
        $account->loadMissing('category');
        $account->histories()->create(['performed_by' => $actor->id, 'financial_entry_id' => $entry?->id, 'event' => $event, 'description' => $description,
            'snapshot' => [...$account->only(['type', 'customer_id', 'service_order_id', 'service_order_quote_id', 'description', 'counterparty_snapshot', 'financial_category_id', 'original_cents', 'discount_cents', 'addition_cents', 'net_cents', 'settled_cents', 'status', 'issued_on', 'due_on', 'notes']), 'category_name' => $account->category->name], 'created_at' => now()]);
    }

    // Caller and service both lock OS before account. Approval and obligation commit together.
    public function fromOrder(ServiceOrder $order, User $actor): FinancialAccount
    {
        return DB::transaction(function () use ($order, $actor) {
            $order = ServiceOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('view', $order);
            $quote = $order->quotes()->orderByDesc('version')->lockForUpdate()->first();
            if (! in_array($actor->role->value, ['admin', 'finance', 'attendant'], true) && ! ($actor->role->value === 'customer' && $quote?->approved_by === $actor->id)) {
                Gate::forUser($actor)->authorize('administrative', FinancialAccount::class);
            }
            $this->ensure($quote?->status === 'approved' && $order->status !== ServiceOrderStatus::Cancelled, 'A OS precisa de orçamento atual aprovado e não pode estar cancelada.');
            $amount = Money::cents($quote->total);
            $this->ensure($amount > 0, 'O orçamento deve possuir valor financeiro positivo.');
            $existing = FinancialAccount::where('service_order_id', $order->id)->lockForUpdate()->first();
            if ($existing) {
                $this->ensure($existing->service_order_quote_id === $quote->id, 'A obrigação já está vinculada a outra versão. Solicite revisão administrativa; valores anteriores foram preservados.');

                return $existing;
            }
            $category = FinancialCategory::firstOrCreate(['type' => 'receivable', 'name_key' => 'servicos-de-manutencao'], ['name' => 'Serviços de manutenção', 'is_active' => true]);
            $category = FinancialCategory::whereKey($category->id)->lockForUpdate()->firstOrFail();
            $this->ensure($category->is_active, 'Ative a categoria Serviços de manutenção antes de integrar a OS.');
            $customer = Customer::findOrFail($order->customer_id);
            $account = FinancialAccount::create(['type' => 'receivable', 'customer_id' => $customer->id, 'service_order_id' => $order->id, 'service_order_quote_id' => $quote->id,
                'financial_category_id' => $category->id, 'description' => 'Ordem de serviço '.$order->order_number, 'counterparty_snapshot' => $customer->name,
                'original_cents' => $amount, 'discount_cents' => 0, 'addition_cents' => 0, 'net_cents' => $amount, 'settled_cents' => 0, 'issued_on' => today(), 'due_on' => today(),
                'status' => 'pending', 'created_by' => $actor->id, 'operation_key' => 'os:'.$order->id, 'request_hash' => hash('sha256', 'os:'.$order->id.':'.$quote->id)]);
            $this->history($account, $actor, 'created', 'Obrigação gerada a partir do orçamento aprovado, versão '.$quote->version.'.');

            return $account;
        }, 3);
    }

    public function save(User $actor, array $data, ?FinancialAccount $account = null): FinancialAccount
    {
        Gate::forUser($actor)->authorize('manage', FinancialAccount::class);

        return DB::transaction(function () use ($actor, $data, $account) {
            $this->ensure(! empty($data['confirmed']) && trim($data['reason'] ?? '') !== '', 'Confirme a operação e informe a justificativa.');
            $hash = $this->hash($actor, 'create', $data);
            // The category lock also serializes repeated account creation.
            $category = FinancialCategory::whereKey($data['financial_category_id'])->lockForUpdate()->firstOrFail();
            if (! $account && ($existing = FinancialAccount::where('operation_key', $data['operation_key'])->first())) {
                $this->ensure(hash_equals($existing->request_hash, $hash), 'Chave de operação já utilizada com outros dados.');

                return $existing;
            }
            if ($account) {
                $account = FinancialAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
                $this->ensure(! $account->service_order_id && $account->status !== 'cancelled' && ! $account->entries()->exists(), 'Contas vinculadas à OS, canceladas ou com lançamentos não podem ser editadas.');
                $this->ensure($account->type === $data['type'], 'O tipo da conta não pode ser alterado.');
            }
            $this->ensure(in_array($data['type'], ['receivable', 'payable'], true) && $category->type === $data['type'] && $category->is_active, 'Selecione uma categoria ativa do tipo correto.');
            $original = Money::cents($data['amount']);
            $discount = Money::cents($data['discount'] ?? '0');
            $addition = Money::cents($data['addition'] ?? '0');
            if ($discount !== ($account?->discount_cents ?? 0) || $addition !== ($account?->addition_cents ?? 0)) {
                Gate::forUser($actor)->authorize('administrative', FinancialAccount::class);
            }
            $net = $original - $discount + $addition;
            $this->ensure($original > 0 && $discount <= $original && $net > 0 && $net <= Money::MAX, 'Valores ou desconto inválidos.');
            $customer = $data['type'] === 'receivable' ? Customer::whereKey($data['customer_id'])->lockForUpdate()->firstOrFail() : null;
            $values = ['type' => $data['type'], 'financial_category_id' => $category->id, 'customer_id' => $customer?->id, 'description' => $data['description'],
                'counterparty_snapshot' => $customer?->name ?? $data['counterparty'], 'original_cents' => $original, 'discount_cents' => $discount, 'addition_cents' => $addition,
                'net_cents' => $net, 'issued_on' => $data['issued_on'], 'due_on' => $data['due_on'], 'notes' => $data['notes'] ?? null];
            if ($account) {
                $account->update($values);
            } else {
                $account = FinancialAccount::create([...$values, 'settled_cents' => 0, 'status' => 'pending', 'created_by' => $actor->id, 'operation_key' => $data['operation_key'], 'request_hash' => $hash]);
            }
            $this->history($account, $actor, 'saved', $data['reason']);

            return $account;
        }, 3);
    }

    public function change(User $actor, FinancialAccount $account, string $action, array $data): FinancialAccount
    {
        Gate::forUser($actor)->authorize('administrative', FinancialAccount::class);

        return DB::transaction(function () use ($actor, $account, $action, $data) {
            $account = FinancialAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $this->ensure($account->status !== 'cancelled', 'Conta cancelada.');
            $this->ensure(! empty($data['confirmed']) && ! empty(trim($data['reason'] ?? '')), 'Confirme a operação e informe a justificativa.');
            if ($action === 'cancel') {
                $this->ensure($account->settled_cents === 0, 'Estorne os pagamentos antes de cancelar a conta.');
                $account->status = 'cancelled';
            } else {
                $this->ensure($action === 'discount', 'Operação inválida.');
                $discount = Money::cents($data['discount']);
                $net = $account->original_cents - $discount + $account->addition_cents;
                $this->ensure($discount <= $account->original_cents && $net >= $account->settled_cents && $net >= 0, 'O desconto não pode reduzir a conta abaixo do valor já recebido.');
                $account->discount_cents = $discount;
                $account->net_cents = $net;
                $this->status($account);
            }
            $account->save();
            $this->history($account, $actor, $action, $data['reason']);

            return $account;
        }, 3);
    }

    private function status(FinancialAccount $account): void
    {
        $account->status = $account->settled_cents === $account->net_cents ? 'paid' : ($account->settled_cents > 0 ? 'partially_paid' : 'pending');
    }

    public function record(User $actor, FinancialAccount $account, array $data, ?FinancialEntry $original = null): FinancialEntry
    {
        Gate::forUser($actor)->authorize($original ? 'administrative' : 'settle', $original ? FinancialAccount::class : $account);
        $path = null;
        $mime = null;
        $hashData = $data;
        if (($file = $data['receipt'] ?? null) instanceof UploadedFile) {
            $mime = $file->getMimeType();
            $this->ensure($file->isValid() && $file->getSize() <= 10 * 1024 * 1024 && in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true), 'Comprovante inválido. Use PDF, JPEG, PNG ou WEBP de até 10 MB.');
            if (str_starts_with($mime, 'image/')) {
                $this->ensure(@getimagesize($file->getPathname()) !== false, 'Conteúdo da imagem inválido.');
            } else {
                $this->ensure(str_starts_with(file_get_contents($file->getPathname(), false, null, 0, 5), '%PDF-'), 'Conteúdo PDF inválido.');
            }
            $hashData['receipt_digest'] = hash_file('sha256', $file->getPathname());
        }
        $hash = $this->hash($actor, 'entry:'.$account->id.':'.($original?->id ?? 'settle'), $hashData);
        try {
            $entry = DB::transaction(function () use ($actor, $account, $data, $original, $hash, $file, $mime, &$path) {
                // OS first: same lock order as quote approval and workflow.
                if ($account->service_order_id) {
                    ServiceOrder::whereKey($account->service_order_id)->lockForUpdate()->firstOrFail();
                }
                $account = FinancialAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize($original ? 'administrative' : 'settle', $original ? FinancialAccount::class : $account);
                if ($existing = FinancialEntry::where('operation_key', $data['operation_key'])->first()) {
                    $this->ensure(hash_equals($existing->request_hash, $hash), 'Chave de operação já utilizada com outros dados.');

                    return $existing;
                }
                $this->ensure($account->status !== 'cancelled' && ! empty($data['confirmed']) && trim($data['notes'] ?? '') !== '', 'Confirme a operação, justifique e utilize uma conta ativa.');
                if ($original) {
                    $original = FinancialEntry::whereKey($original->id)->lockForUpdate()->firstOrFail();
                    $this->ensure($original->financial_account_id === $account->id && $original->kind === 'settlement' && ! $original->reversal()->exists(), 'Lançamento não pertence à conta, já estornado ou não estornável.');
                    $amount = $original->amount_cents;
                    $method = $original->payment_method;
                    $account->settled_cents -= $amount;
                } else {
                    $amount = Money::cents($data['amount']);
                    $method = $data['payment_method'];
                    $this->ensure(isset(self::METHODS[$method]) && $amount > 0 && $amount <= $account->balance(), 'Valor superior ao saldo ou forma de pagamento inválida.');
                    if ($account->service_order_id) {
                        $order = ServiceOrder::findOrFail($account->service_order_id);
                        $quote = $order->quotes()->orderByDesc('version')->first();
                        $this->ensure($order->status !== ServiceOrderStatus::Cancelled && $quote?->status === 'approved' && $quote->id === $account->service_order_quote_id, 'O orçamento atual precisa estar aprovado e vinculado à conta; OS cancelada não pode receber.');
                    }
                    $account->settled_cents += $amount;
                }
                $when = Carbon::parse($data['occurred_at']);
                $this->ensure($when->lte(now()) && $when->gte($account->issued_on), 'Data efetiva inválida ou anterior à emissão.');
                if ($original) {
                    $this->ensure($when->gte($original->occurred_at), 'O estorno não pode preceder o lançamento original.');
                }
                $this->ensure($account->settled_cents >= 0 && $account->settled_cents <= $account->net_cents, 'Saldo inconsistente.');
                if ($file instanceof UploadedFile) {
                    // Unique path on every retry; file compensation occurs on transaction failure.
                    $path = $file->store('receipts', 'financial_receipts');
                }
                $account->load('category');
                $entry = FinancialEntry::create(['financial_account_id' => $account->id, 'reversal_of_id' => $original?->id, 'kind' => $original ? 'reversal' : 'settlement', 'amount_cents' => $amount,
                    'payment_method' => $method, 'transaction_reference' => $data['transaction_reference'] ?? null, 'notes' => $data['notes'], 'occurred_at' => $when, 'performed_by' => $actor->id,
                    'operation_key' => $data['operation_key'], 'request_hash' => $hash, 'account_description_snapshot' => $account->description, 'counterparty_snapshot' => $account->counterparty_snapshot,
                    'category_snapshot' => $account->category->name, 'receipt_path' => $path, 'receipt_mime' => $mime]);
                $this->status($account);
                $account->save();
                $this->history($account, $actor, $original ? 'reversed' : 'settled', $data['notes'], $entry);
                app(OutboxRecorder::class)->financial($account, $entry, $actor);

                return $entry;
            }); // No automatic retry after file write: avoids orphan originals on deadlock retry.

            return $entry;
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('financial_receipts')->delete($path);
            }
            throw $error;
        }
    }
}
