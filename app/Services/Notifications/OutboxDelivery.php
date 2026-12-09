<?php

namespace App\Services\Notifications;

use App\Models\FinancialAccount;
use App\Models\NotificationOutbox;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\StockBalance;
use App\Models\User;
use App\Support\StockQuantity;
use Illuminate\Support\Facades\Gate;

class OutboxDelivery
{
    public function deliver(NotificationOutbox $event): string
    {
        $user = User::with(['employee', 'customer'])->lockForUpdate()->find($event->recipient_id);
        if (! $user || ! $user->canAccessSystem() || $user->id === $event->actor_id) {
            return 'skipped_recipient';
        }
        $subject = match ($event->subject_type) {
            'service_order' => ServiceOrder::lockForUpdate()->find($event->subject_id),
            'account' => FinancialAccount::lockForUpdate()->find($event->subject_id),
            'product' => Product::lockForUpdate()->find($event->subject_id),
            default => null,
        };
        if (! $subject || ! app(OutboxRecipients::class)->allowed($user, $event->event_type, $subject)) {
            return 'skipped_authorization';
        }
        if ($event->subject_type === 'service_order') {
            if (! Gate::forUser($user)->allows('view', $subject)) {
                return 'skipped_authorization';
            }
            if ($event->event_type === 'assigned' && $subject->assigned_technician_id !== ($event->context['technician_id'] ?? null)) {
                return 'skipped_obsolete';
            }
            if ($event->event_type === 'quote_prepared' && ($subject->status->value !== 'awaiting_approval' || $subject->quotes()->orderByDesc('version')->value('id') !== ($event->context['quote_id'] ?? null))) {
                return 'skipped_obsolete';
            }
            if ($event->event_type === 'ready_for_delivery' && $subject->status->value !== 'ready_for_delivery') {
                return 'skipped_obsolete';
            }
        }
        if ($event->subject_type === 'account' && (! Gate::forUser($user)->allows('view', $subject) || ($event->event_type === 'account_overdue' && ! $subject->overdue()))) {
            return 'skipped_obsolete';
        }
        if ($event->event_type === 'stock_low') {
            // Stock writers lock product first, then its balance. A locking read sees
            // the current balance even when earlier reads established a MySQL snapshot.
            $balance = StockBalance::where('product_id', $subject->id)->lockForUpdate()->first();
            if (! $subject->is_active || ! $balance || $balance->minimum_quantity === null
                || StockQuantity::milli($balance->quantity_on_hand, null, true) - StockQuantity::milli($balance->quantity_reserved, null, true) > StockQuantity::milli($balance->minimum_quantity, null, true)) {
                return 'skipped_obsolete';
            }
        }
        $titles = ['opened' => 'Nova ordem de serviço', 'assigned' => 'Ordem atribuída a você', 'assessment' => 'Avaliação técnica registrada', 'quote_prepared' => 'Orçamento disponível', 'quote_approved' => 'Orçamento aprovado', 'quote_rejected' => 'Orçamento recusado', 'completed' => 'Serviço concluído', 'ready_for_delivery' => 'Equipamento pronto para retirada', 'cancelled' => 'Ordem de serviço cancelada', 'payment_recorded' => 'Pagamento registrado', 'payment_reversed' => 'Estorno registrado', 'account_overdue' => 'Conta vencida', 'stock_low' => 'Estoque abaixo do mínimo'];
        if (! isset($titles[$event->event_type])) {
            throw new \LogicException('Unsupported outbox event.');
        }
        app(InternalNotifications::class)->record($user, [
            'origin_key' => 'outbox:'.$event->id, 'kind' => $event->subject_type, 'entity_id' => $subject->id,
            'title' => $titles[$event->event_type], 'message' => 'Há uma atualização disponível. Consulte o registro para mais informações.',
        ]);

        return 'delivered';
    }
}
