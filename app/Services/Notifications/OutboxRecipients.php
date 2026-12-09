<?php

namespace App\Services\Notifications;

use App\Models\User;

class OutboxRecipients
{
    public const ORDER_EVENTS = ['opened', 'assigned', 'assessment', 'quote_prepared', 'quote_approved', 'quote_rejected', 'completed', 'ready_for_delivery', 'cancelled'];

    public function ids(string $event, object $subject)
    {
        $ids = [];
        $roles = [];
        if (in_array($event, ['payment_recorded', 'payment_reversed', 'account_overdue'], true)) {
            $roles = ['admin', 'finance'];
        } elseif ($event === 'stock_low') {
            $roles = ['admin', 'attendant'];
        } elseif ($event === 'assigned') {
            $ids = [$subject->assigned_technician_id];
        } elseif (in_array($event, ['quote_prepared', 'ready_for_delivery'], true)) {
            $ids = [$subject->customer?->user_id];
        } else {
            $opener = $subject->openedBy;
            if ($event !== 'opened' && $opener?->role->value === 'attendant' && $opener->canAccessSystem()) {
                $ids[] = $opener->id;
                $roles = ['admin'];
            } else {
                $roles = ['admin', 'attendant'];
            }
            if ($event === 'cancelled') {
                $ids[] = $subject->assigned_technician_id;
                $ids[] = $subject->customer?->user_id;
            }
        }

        return User::where('is_active', true)->where(fn ($q) => $q->whereIn('id', array_filter($ids))->orWhereIn('role', $roles))
            ->when($event === 'assigned', fn ($q) => $q->where('role', 'technician'))
            ->when(in_array($event, ['quote_prepared', 'ready_for_delivery'], true), fn ($q) => $q->where('role', 'customer'))->orderBy('id');
    }

    public function allowed(User $user, string $event, object $subject): bool
    {
        // Reuse exactly the selection rules on fresh state, not the browser or an old role snapshot.
        return $user->canAccessSystem() && $this->ids($event, $subject)->whereKey($user->id)->exists();
    }
}
