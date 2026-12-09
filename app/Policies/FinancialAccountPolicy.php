<?php

namespace App\Policies;

use App\Enums\UserRole as Role;
use App\Models\FinancialAccount;
use App\Models\User;

class FinancialAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Finance, Role::Viewer], true);
    }

    public function manage(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Finance], true);
    }

    public function administrative(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    public function view(User $user, FinancialAccount $account): bool
    {
        if ($this->viewAny($user) || ($user->role === Role::Attendant && $account->service_order_id !== null)) {
            return true;
        }

        if ($user->role !== Role::Customer || $account->type !== 'receivable') {
            return false;
        }

        $customer = $user->customer;

        return $customer !== null
            && $customer->id !== null
            && $account->customer_id !== null
            && $customer->id === $account->customer_id;
    }

    public function settle(User $user, FinancialAccount $account): bool
    {
        return $this->manage($user) || ($user->role === Role::Attendant && $account->type === 'receivable' && $account->service_order_id !== null);
    }
}
