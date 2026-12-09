<?php

namespace App\Services\Email;

use App\Models\EmailDelivery;
use App\Models\ServiceOrder;
use App\Services\Team\TeamAssignments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EmailRecorder
{
    public const CUSTOMER_EVENTS = ['quote_prepared', 'quote_approved', 'quote_rejected', 'ready_for_delivery'];

    public function order(ServiceOrder $order, string $type, int $history): void
    {
        $event = match ($type) {
            'assigned', 'quote_prepared' => $type,
            'quote_decided' => $order->status->value === 'approved' ? 'quote_approved' : 'quote_rejected',
            'transition' => $order->status->value === 'ready_for_delivery' ? 'ready_for_delivery' : null,
            default => null,
        };
        if ($event !== null) {
            $context = ['customer_id' => $order->customer_id, 'technician_id' => $order->assigned_technician_id];
            if ($event === 'assigned') {
                $context['assignment_version'] = (int) $order->assignment_version;
            }
            if (str_starts_with($event, 'quote_')) {
                $context['quote_id'] = $order->quotes()->orderByDesc('version')->value('id');
            }
            $this->record($order, 'order-history:'.$history, $event, $context);
        }
    }

    public function record(ServiceOrder $order, string $key, string $event, array $context): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Email outbox requires the business transaction.');
        }
        if (! in_array($event, [...self::CUSTOMER_EVENTS, 'assigned', 'order_overdue'], true) || strlen($key) > 160 || trim($key) === '') {
            throw new \LogicException('Unsupported email event.');
        }
        $recipient = in_array($event, self::CUSTOMER_EVENTS, true) ? $order->customer?->user_id : $order->assigned_technician_id;
        if (! $recipient) {
            return;
        }
        $context = array_intersect_key($context, array_flip(['customer_id', 'technician_id', 'quote_id', 'deadline', 'assignment_version']));
        foreach ($context as $field => $value) {
            if ($field === 'deadline' ? (! is_string($value) || $value !== $order->estimated_completion_at?->toIso8601String()) : ($value !== null && ! is_int($value))) {
                throw new \LogicException('Email context only accepts resource identifiers and the current deadline.');
            }
        }
        if ($event === 'assigned' && (! is_int($context['assignment_version'] ?? null) || $context['assignment_version'] < 1
            || $context['assignment_version'] !== (int) $order->assignment_version)) {
            throw new \LogicException('Assignment email requires the current assignment version.');
        }
        EmailDelivery::firstOrCreate(['event_key' => $key, 'recipient_id' => $recipient, 'channel' => 'email'], [
            'id' => (string) Str::uuid(), 'event_type' => $event, 'service_order_id' => $order->id,
            'context' => $context, 'status' => 'pending', 'available_at' => now(),
        ]);
    }

    public function scan(): int
    {
        $found = 0;
        foreach (ServiceOrder::whereNotIn('status', TeamAssignments::CLOSED)->where('estimated_completion_at', '<', now())->whereNotNull('assigned_technician_id')->lazyById(100) as $order) {
            DB::transaction(function () use ($order, &$found) {
                $order = ServiceOrder::lockForUpdate()->find($order->id);
                if (! $order || in_array($order->status->value, TeamAssignments::CLOSED, true) || ! $order->estimated_completion_at?->isPast()) {
                    return;
                }
                $deadline = $order->estimated_completion_at->toIso8601String();
                $this->record($order, 'order-overdue:'.$order->id.':'.$deadline, 'order_overdue', ['technician_id' => $order->assigned_technician_id, 'deadline' => $deadline]);
                $found++;
            });
        }

        return $found;
    }
}
