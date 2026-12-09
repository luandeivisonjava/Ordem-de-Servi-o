<?php

namespace App\Services\Stock;

use App\Enums\StockMovementType as Type;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\ServiceOrders\OrderQuotes;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Support\StockQuantity as Quantity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StockService
{
    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['stock' => $message]);
        }
    }

    private function balance(Product $product): StockBalance
    {
        // Caller holds the product lock. Zero initialization is not an opening balance.
        DB::table('stock_balances')->upsert([['product_id' => $product->id, 'quantity_on_hand' => '0.000', 'quantity_reserved' => '0.000', 'created_at' => now(), 'updated_at' => now()]], ['product_id'], ['product_id']);

        return StockBalance::where('product_id', $product->id)->lockForUpdate()->firstOrFail();
    }

    public function minimum(User $actor, Product $product, mixed $value): StockBalance
    {
        Gate::forUser($actor)->authorize('adjust', StockBalance::class);

        return DB::transaction(function () use ($product, $value) {
            $product = Product::lockForUpdate()->findOrFail($product->id);
            $balance = $this->balance($product);
            $balance->minimum_quantity = $value === null || $value === '' ? null : Quantity::decimal(Quantity::milli($value, $product->unit_of_measure, true));
            $balance->save();

            return $balance;
        });
    }

    public function perform(User $actor, string $action, array $data, ?ServiceOrder $order = null): StockMovement
    {
        $this->ensure(in_array($action, $order ? ['reserve', 'release', 'consume', 'return'] : ['entry', 'exit', 'initial_balance', 'adjustment_in', 'adjustment_out'], true), 'Operação de estoque inválida para este contexto.');

        return $this->execute($actor, $action, $data, $order);
    }

    private function execute(User $actor, string $action, array $data, ?ServiceOrder $order, bool $internal = false): StockMovement
    {
        $ability = match ($action) {
            'reserve' => 'reserve','release' => 'release','consume' => 'consume','return' => 'return','adjustment_in','adjustment_out','initial_balance' => 'adjust',default => 'manage'
        };
        if (! $internal) {
            Gate::forUser($actor)->authorize($ability, $order ? [StockBalance::class, $order] : StockBalance::class);
        }
        // References are immutable; resolve the product before starting the locked transaction.
        $reference = $action === 'release' || ($action === 'consume' && ! empty($data['reservation_id'])) ? StockReservation::where('service_order_id', $order?->id)->findOrFail($data['reservation_id']) : null;
        $original = $action === 'return' ? StockMovement::where('service_order_id', $order?->id)->where('movement_type', Type::Consumption->value)->findOrFail($data['original_movement_id']) : null;
        $productId = $reference?->product_id ?? $original?->product_id ?? (int) $data['product_id'];
        $this->ensure(empty($data['product_id']) || (int) $data['product_id'] === $productId, 'O produto informado não corresponde à reserva ou ao consumo.');
        ksort($data);
        $hash = hash('sha256', json_encode([$actor->id, $action, $order?->id, $data], JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($actor, $action, $data, $order, $internal, $ability, $reference, $original, $productId, $hash) {
                $order = $order ? ServiceOrder::lockForUpdate()->findOrFail($order->id) : null;
                if (! $internal) {
                    Gate::forUser($actor)->authorize($ability, $order ? [StockBalance::class, $order] : StockBalance::class);
                }
                $product = Product::lockForUpdate()->findOrFail($productId);
                $balance = $this->balance($product);
                $existing = StockMovement::where('operation_key', $data['operation_key'])->first();
                if ($existing) {
                    $this->ensure($existing->request_hash === $hash, 'Esta chave já foi usada para outra operação.');

                    return $existing;
                }
                $this->ensure($product->is_active || in_array($action, ['release', 'return'], true), 'Produtos inativos não podem receber novas operações de uso ou movimentação manual.');
                $this->ensure($internal || ! empty($data['confirmed']), 'Confirme explicitamente a operação de estoque.');
                $this->ensure(! empty($data['description']), 'Informe a descrição ou justificativa da operação.');
                $hand = Quantity::milli($balance->quantity_on_hand, null, true);
                $reserved = Quantity::milli($balance->quantity_reserved, null, true);
                $reservation = $reference ? StockReservation::lockForUpdate()->findOrFail($reference->id) : null;
                $quantity = $action === 'release' ? $reservation->remaining() : Quantity::milli($data['quantity'], $product->unit_of_measure);
                $this->ensure($quantity > 0, 'A reserva não possui quantidade pendente de liberação.');
                $type = match ($action) {
                    'reserve' => Type::Reservation,'release' => Type::ReservationRelease,'consume' => Type::Consumption,'return' => Type::Return,default => Type::from($action)
                };
                if (in_array($action, ['entry', 'initial_balance', 'adjustment_in'], true)) {
                    if ($action === 'initial_balance') {
                        $this->ensure(! StockMovement::where('product_id', $product->id)->exists() && $hand === 0 && $reserved === 0, 'O saldo inicial só pode ser informado antes da primeira movimentação.');
                    }
                    $hand += $quantity;
                } elseif (in_array($action, ['exit', 'adjustment_out'], true)) {
                    $this->ensure($quantity <= $hand - $reserved, 'Saldo disponível insuficiente. Reservas não podem ser comprometidas.');
                    $hand -= $quantity;
                } elseif ($action === 'reserve') {
                    $this->ensure(in_array($order->status->value, ['open', 'received', 'under_evaluation', 'awaiting_approval', 'approved', 'in_progress'], true), 'Esta etapa da OS não permite novas reservas.');
                    if (! empty($data['quote_item_id'])) {
                        $quote = $order->quotes()->orderByDesc('version')->lockForUpdate()->first();
                        $item = $quote?->items()->where('product_id', $product->id)->find($data['quote_item_id']);
                        $this->ensure($quote?->status === 'approved' && $item !== null, 'A reserva exige item de produto da versão atual aprovada desta OS.');
                        $this->ensure($item->unit_of_measure_snapshot === null || $item->unit_of_measure_snapshot === $product->unit_of_measure->value, 'A unidade do orçamento difere do cadastro atual. Revise o orçamento antes de reservar.');
                    } else {
                        $this->ensure($actor->role === UserRole::Admin && ! empty($data['unquoted_confirmed']), 'Reserva sem item orçado exige administrador, confirmação da exceção e justificativa.');
                    }
                    $this->ensure($quantity <= $hand - $reserved, 'Saldo disponível insuficiente para a reserva.');
                    $reservation = StockReservation::create(['service_order_id' => $order->id, 'product_id' => $product->id, 'service_order_quote_item_id' => $data['quote_item_id'] ?? null, 'quantity' => Quantity::decimal($quantity), 'quantity_consumed' => '0.000', 'quantity_released' => '0.000', 'status' => 'active', 'reserved_by' => $actor->id, 'notes' => $data['description']]);
                    $reserved += $quantity;
                } elseif ($action === 'release') {
                    $this->ensure(in_array($reservation->status, ['active', 'partially_consumed'], true), 'Esta reserva já foi encerrada.');
                    $reservation->quantity_released = Quantity::decimal(Quantity::milli($reservation->quantity_released, null, true) + $quantity);
                    $reservation->status = 'released';
                    $reservation->released_by = $actor->id;
                    $reservation->released_at = now();
                    $reservation->save();
                    $reserved -= $quantity;
                } elseif ($action === 'consume') {
                    $this->ensure($order->status->value === 'in_progress', 'Consumo é permitido somente durante a execução da OS.');
                    if ($reservation) {
                        $this->ensure(in_array($reservation->status, ['active', 'partially_consumed'], true) && $quantity <= $reservation->remaining(), 'Consumo superior à reserva ativa.');
                        $reservation->quantity_consumed = Quantity::decimal(Quantity::milli($reservation->quantity_consumed, null, true) + $quantity);
                        $reservation->status = $reservation->remaining() === 0 ? 'consumed' : 'partially_consumed';
                        $reservation->consumed_at = now();
                        $reservation->save();
                        $reserved -= $quantity;
                    } else {
                        $this->ensure($actor->role === UserRole::Admin && ! empty($data['direct_confirmed']), 'Consumo direto exige administrador e confirmação explícita.');
                        $this->ensure(! StockReservation::where('service_order_id', $order->id)->where('product_id', $product->id)->whereIn('status', ['active', 'partially_consumed'])->exists(), 'Utilize a reserva ativa correspondente antes de consumir diretamente.');
                        $this->ensure($quantity <= $hand - $reserved, 'Saldo disponível insuficiente.');
                    }
                    $this->ensure($quantity <= $hand, 'Saldo físico insuficiente.');
                    $hand -= $quantity;
                } elseif ($action === 'return') {
                    $original = StockMovement::lockForUpdate()->findOrFail($original->id);
                    $returned = 0;
                    foreach ($original->returns()->get() as $return) {
                        $returned += Quantity::milli($return->quantity, null, true);
                    }
                    $this->ensure($quantity <= Quantity::milli($original->quantity) - $returned, 'A devolução supera o consumo ainda não devolvido.');
                    $hand += $quantity;
                }
                $this->ensure($hand >= 0 && $reserved >= 0 && $reserved <= $hand && $hand <= Quantity::MAX, 'A operação excede os limites ou viola a integridade do saldo.');
                $cost = in_array($action, ['reserve', 'release'], true) ? null : ($action === 'return' ? $original->unit_cost : ($data['unit_cost'] ?? ($action === 'consume' ? $product->reference_cost : null)));
                $total = null;
                if ($cost !== null) {
                    $this->ensure(is_string($cost) || is_int($cost), 'Informe o custo como valor decimal textual, sem números binários de ponto flutuante.');
                    $cents = OrderQuotes::cents((string) $cost);
                    $total = OrderQuotes::decimal($action === 'return' ? $this->cost($returned + $quantity, $cents) - $this->cost($returned, $cents) : $this->cost($quantity, $cents));
                    $cost = OrderQuotes::decimal($cents);
                }
                $balance->quantity_on_hand = Quantity::decimal($hand);
                $balance->quantity_reserved = Quantity::decimal($reserved);
                $balance->save();
                $movement = StockMovement::create(['product_id' => $product->id, 'movement_type' => $type, 'quantity' => Quantity::decimal($quantity), 'unit_cost' => $cost, 'total_cost' => $total,
                    'service_order_id' => $order?->id, 'stock_reservation_id' => $reservation?->id, 'original_movement_id' => $original?->id,
                    'reference_type' => $order ? 'service_order' : null, 'reference_id' => $order?->id, 'document_number' => $data['document_number'] ?? null,
                    'product_code_snapshot' => $product->code, 'product_name_snapshot' => $product->name, 'unit_of_measure_snapshot' => $product->unit_of_measure->value,
                    'description' => $data['description'], 'performed_by' => $actor->id, 'occurred_at' => $data['occurred_at'] ?? now(), 'operation_key' => $data['operation_key'], 'request_hash' => $hash]);
                if ($order) {
                    app(OrderWorkflow::class)->event($order, $actor, $order->status, 'stock_movement', $type->label().' · '.$product->code.' · '.Quantity::decimal($quantity).' '.$product->unit_of_measure->value.' · '.$data['description']);
                }

                return $movement;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = StockMovement::where('operation_key', $data['operation_key'])->first();
            if ($existing && $existing->request_hash === $hash) {
                return $existing;
            }
            throw ValidationException::withMessages(['operation_key' => 'A chave da operação já foi utilizada. Recarregue o formulário.']);
        }
    }

    public function releaseAll(ServiceOrder $order, User $actor, string $reason): void
    {
        DB::transaction(function () use ($order, $actor, $reason) {
            $order = ServiceOrder::lockForUpdate()->findOrFail($order->id);
            $this->ensure($actor->role === UserRole::Admin || $actor->role === UserRole::Attendant || ($actor->role === UserRole::Technician && $order->assigned_technician_id === $actor->id), 'Usuário não autorizado a liberar reservas nesta etapa.');
            foreach ($order->stockReservations()->whereIn('status', ['active', 'partially_consumed'])->orderBy('product_id')->orderBy('id')->get() as $reservation) {
                // Workflow already holds/authorizes the order. A technician completing it may release leftovers.
                $data = ['reservation_id' => $reservation->id, 'description' => $reason, 'confirmed' => true, 'operation_key' => 'workflow:'.$order->id.':'.$reservation->id];
                $this->execute($actor, 'release', $data, $order, true);
            }
        });
    }

    private function cost(int $quantity, int $cents): int
    {
        $whole = intdiv($quantity, 1000);
        $tail = intdiv(($quantity % 1000) * $cents + 500, 1000);
        $this->ensure($cents === 0 || $whole <= intdiv(99999999999999 - $tail, $cents), 'O custo total excede o limite suportado.');

        return $whole * $cents + $tail;
    }
}
