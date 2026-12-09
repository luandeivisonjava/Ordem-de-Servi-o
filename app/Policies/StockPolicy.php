<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ServiceOrder;
use App\Models\User;

class StockPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role !== UserRole::Customer;
    }

    public function manage(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Attendant], true);
    }

    public function adjust(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function reserve(User $user, ServiceOrder $order): bool
    {
        return $this->manage($user);
    }

    public function consume(User $user, ServiceOrder $order): bool
    {
        return $user->role === UserRole::Admin || ($user->role === UserRole::Technician && $order->assigned_technician_id === $user->id);
    }

    public function return(User $user, ServiceOrder $order): bool
    {
        return $this->consume($user, $order);
    }

    public function release(User $user, ServiceOrder $order): bool
    {
        return $this->manage($user);
    }

    public function direct(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }
}
