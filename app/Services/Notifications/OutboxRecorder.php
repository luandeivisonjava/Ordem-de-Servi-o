<?php

namespace App\Services\Notifications;

use App\Models\FinancialAccount;
use App\Models\FinancialEntry;
use App\Models\NotificationOutbox;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OutboxRecorder
{
    public function order(ServiceOrder $order, User $actor, string $type, int $history): void
    {
        $event = match ($type) {
            'opened', 'assigned', 'assessment', 'quote_prepared' => $type,
            'quote_decided' => $order->status->value === 'approved' ? 'quote_approved' : 'quote_rejected',
            'transition' => in_array($order->status->value, ['completed', 'ready_for_delivery', 'cancelled'], true) ? $order->status->value : null,
            default => null,
        };
        if ($event === null) {
            return;
        }
        $context = ['customer_id' => $order->customer_id];
        if ($event === 'assigned') {
            $context['technician_id'] = $order->assigned_technician_id;
        }
        if (in_array($event, ['quote_prepared', 'quote_approved', 'quote_rejected'], true)) {
            $context['quote_id'] = $order->quotes()->orderByDesc('version')->value('id');
        }
        $this->record('order-history:'.$history, $event, 'service_order', $order, $actor->id, $context);
    }

    public function financial(FinancialAccount $account, FinancialEntry $entry, User $actor): void
    {
        $this->record('financial-entry:'.$entry->id, $entry->kind === 'reversal' ? 'payment_reversed' : 'payment_recorded', 'account', $account, $actor->id);
    }

    public function record(string $key, string $event, string $kind, object $subject, ?int $actor, array $context = []): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Outbox requires the business transaction.');
        }
        $expectedKind = match (true) {
            in_array($event, OutboxRecipients::ORDER_EVENTS, true) => 'service_order',
            in_array($event, ['payment_recorded', 'payment_reversed', 'account_overdue'], true) => 'account',
            $event === 'stock_low' => 'product',
            default => null,
        };
        if ($expectedKind !== $kind || strlen($key) > 160 || trim($key) === '' || ! $subject->id) {
            throw new \LogicException('Unsupported outbox reference.');
        }
        $context = array_intersect_key($context, array_flip(['customer_id', 'technician_id', 'quote_id']));
        foreach ($context as $value) {
            if ($value !== null && ! is_int($value)) {
                throw new \LogicException('Outbox context only accepts identifiers.');
            }
        }
        foreach (app(OutboxRecipients::class)->ids($event, $subject)->where('id', '!=', $actor ?? 0)->with(['employee', 'customer'])->lazyById(100) as $recipient) {
            if (! $recipient->canAccessSystem()) {
                continue;
            }
            $id = (string) Str::uuid();
            NotificationOutbox::firstOrCreate(['event_key' => $key, 'recipient_id' => $recipient->id], [
                'id' => $id, 'event_type' => $event, 'subject_type' => $kind, 'subject_id' => $subject->id, 'actor_id' => $actor,
                'context' => $context, 'status' => 'pending', 'available_at' => now(),
            ]);
        }
    }
}
