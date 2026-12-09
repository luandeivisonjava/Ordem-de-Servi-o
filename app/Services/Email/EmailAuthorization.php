<?php

namespace App\Services\Email;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\EmailDelivery;
use App\Models\Employee;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Team\TeamAssignments;
use Illuminate\Support\Facades\Gate;

class EmailAuthorization
{
    // Caller owns the delivery lock and transaction. Use current reads for all ownership checks.
    public function resolve(EmailDelivery $delivery): ?array
    {
        $order = ServiceOrder::lockForUpdate()->find($delivery->service_order_id);
        $user = User::lockForUpdate()->find($delivery->recipient_id);
        if (! $order || ! $user || ! $user->is_active) {
            return null;
        }
        $user->setRelation('employee', Employee::where('user_id', $user->id)->lockForUpdate()->first());
        if (! $user->canAccessSystem() || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)
            || (config('operational_email.require_verified') && $user->email_verified_at === null)
            || ! app(CommunicationPreferences::class)->operationalAllowed($user)) {
            return null;
        }
        if (in_array($delivery->event_type, EmailRecorder::CUSTOMER_EVENTS, true)) {
            $customer = Customer::whereKey($order->customer_id)->lockForUpdate()->first();
            if ($user->role !== UserRole::Customer || ! $customer || $customer->user_id !== $user->id
                || $order->customer_id !== ($delivery->context['customer_id'] ?? null)) {
                return null;
            }
            $user->setRelation('customer', $customer);
        } else {
            if ($user->role !== UserRole::Technician || $order->assigned_technician_id !== $user->id
                || $order->assigned_technician_id !== ($delivery->context['technician_id'] ?? null)) {
                return null;
            }
        }
        if (! Gate::forUser($user)->allows('view', $order)) {
            return null;
        }
        if ($delivery->event_type === 'assigned' && (! is_int($delivery->context['assignment_version'] ?? null)
            || $delivery->context['assignment_version'] < 1
            || $delivery->context['assignment_version'] !== (int) $order->assignment_version)) {
            return null;
        }
        if (str_starts_with($delivery->event_type, 'quote_')) {
            $quote = $order->quotes()->orderByDesc('version')->lockForUpdate()->first();
            $expected = match ($delivery->event_type) {
                'quote_prepared' => 'pending', 'quote_approved' => 'approved', 'quote_rejected' => 'rejected',
            };
            if (! $quote || $quote->id !== ($delivery->context['quote_id'] ?? null) || $quote->status !== $expected
                || ($delivery->event_type === 'quote_prepared' && $order->status->value !== 'awaiting_approval')) {
                return null;
            }
        }
        if ($delivery->event_type === 'ready_for_delivery' && $order->status->value !== 'ready_for_delivery') {
            return null;
        }
        if ($delivery->event_type === 'order_overdue' && (in_array($order->status->value, TeamAssignments::CLOSED, true)
            || ! $order->estimated_completion_at?->isPast() || $order->estimated_completion_at->toIso8601String() !== ($delivery->context['deadline'] ?? null))) {
            return null;
        }
        if (! in_array($delivery->event_type, [...EmailRecorder::CUSTOMER_EVENTS, 'assigned', 'order_overdue'], true)) {
            return null;
        }
        $url = route($user->role === UserRole::Customer ? 'portal.service-orders.show' : 'admin.service-orders.show', $order);
        $parts = parse_url($url);
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query'])) {
            throw new \LogicException('Invalid protected application URL.');
        }

        return ['email' => $user->email, 'url' => $url];
    }
}
