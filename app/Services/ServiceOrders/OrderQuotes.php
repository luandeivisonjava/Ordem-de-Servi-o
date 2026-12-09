<?php

namespace App\Services\ServiceOrders;

use App\Enums\ServiceOrderStatus as Status;
use App\Enums\UserRole;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Catalogs\QuoteCatalogItems;
use App\Services\Finance\FinancialService;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

class OrderQuotes
{
    public function __construct(private OrderWorkflow $workflow) {}

    public static function cents(string $value): int
    {
        if (! preg_match('/^\d{1,9}(?:\.\d{1,2})?$/D', $value)) {
            throw ValidationException::withMessages(['items' => 'Informe valores monetários válidos com até duas casas decimais.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $value), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    public static function decimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public function prepare(ServiceOrder $order, User $actor, array $data): ServiceOrder
    {
        return $this->workflow->locked($order, $actor, 'quote', function ($order) use ($actor, $data) {
            $this->workflow->state($order, [Status::UnderEvaluation, Status::AwaitingApproval, Status::Rejected]);
            $this->workflow->ensure($order->assessments()->exists(), 'Registre a avaliação técnica antes do orçamento.');
            $this->workflow->ensure(count($data['items']) >= 1 && count($data['items']) <= 30, 'Informe de um a trinta itens.');
            $items = [];
            $subtotal = 0;
            foreach (app(QuoteCatalogItems::class)->resolve($data['items']) as $item) {
                $quantity = filter_var($item['quantity'], FILTER_VALIDATE_INT);
                $this->workflow->ensure($quantity !== false && $quantity >= 1 && $quantity <= 1000, 'Informe uma quantidade inteira entre 1 e 1000.');
                $unitPrice = self::cents((string) $item['unit_price']);
                $total = $quantity * $unitPrice;
                $subtotal += $total;
                $items[] = [...$item, 'quantity' => $quantity, 'unit_price' => self::decimal($unitPrice), 'total' => self::decimal($total)];
            }
            $discount = self::cents((string) ($data['discount'] ?? '0'));
            $this->workflow->ensure($discount <= $subtotal && $subtotal <= 99999999999999, 'O desconto não pode superar o subtotal e o total deve respeitar o limite permitido.');
            $latest = $order->quotes()->orderByDesc('version')->first();
            if ($latest?->status === 'pending') {
                $latest->update(['status' => 'superseded']);
            }
            $quote = $order->quotes()->create([
                'version' => ($latest?->version ?? 0) + 1, 'subtotal' => self::decimal($subtotal), 'discount' => self::decimal($discount),
                'total' => self::decimal($subtotal - $discount), 'status' => 'pending', 'notes' => $data['notes'] ?? null, 'prepared_by' => $actor->id,
            ]);
            $quote->items()->createMany($items);
            $this->workflow->move($order, $actor, Status::AwaitingApproval, 'quote_prepared');
        });
    }

    public function decide(ServiceOrder $order, User $actor, array $data): ServiceOrder
    {
        return $this->workflow->locked($order, $actor, 'decide', function ($order) use ($actor, $data) {
            $this->workflow->state($order, [Status::AwaitingApproval]);
            $quote = $order->quotes()->orderByDesc('version')->lockForUpdate()->first();
            $this->workflow->ensure($quote !== null && $quote->id === (int) $data['quote_id'] && $quote->status === 'pending', 'Somente a versão atual pendente pode receber uma decisão.');
            $approved = $data['decision'] === 'approved';
            $this->workflow->ensure(in_array($data['decision'], ['approved', 'rejected'], true), 'Decisão inválida.');
            $this->workflow->ensure($approved || ! empty($data['notes']), 'Informe o motivo da rejeição.');
            $this->workflow->ensure($actor->role === UserRole::Customer || ! empty($data['notes']), 'Registre a observação da decisão recebida presencialmente, incluindo quem a informou.');
            $quote->update([
                'status' => $data['decision'], 'approved_by' => $actor->id,
                'approved_at' => $approved ? now() : null, 'rejected_at' => $approved ? null : now(),
                'rejection_reason' => $approved ? null : $data['notes'], 'decision_notes' => $data['notes'] ?? null,
            ]);
            $this->workflow->move($order, $actor, $approved ? Status::Approved : Status::Rejected, 'quote_decided', $data['notes'] ?? null);
            if ($approved && Money::cents($quote->total) > 0) {
                app(FinancialService::class)->fromOrder($order, $actor);
            }
        });
    }
}
