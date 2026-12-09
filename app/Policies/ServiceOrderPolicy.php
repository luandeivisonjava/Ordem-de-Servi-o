<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderPhoto;
use App\Models\User;

class ServiceOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role !== UserRole::Customer;
    }

    public function view(User $user, ServiceOrder $order): bool
    {
        return match ($user->role) {
            UserRole::Customer => $user->customer?->id === $order->customer_id,
            UserRole::Technician => $order->assigned_technician_id === $user->id,
            default => $this->viewAny($user),
        };
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Attendant], true);
    }

    public function receive(User $user, ServiceOrder $order): bool
    {
        return $this->create($user);
    }

    public function technical(User $user, ServiceOrder $order): bool
    {
        return $user->role === UserRole::Admin || ($user->role === UserRole::Technician && $this->view($user, $order));
    }

    public function quote(User $user, ServiceOrder $order): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function decide(User $user, ServiceOrder $order): bool
    {
        return $this->create($user) || ($user->role === UserRole::Customer && $this->view($user, $order));
    }

    public function deliver(User $user, ServiceOrder $order): bool
    {
        return $this->create($user);
    }

    public function assign(User $user, ServiceOrder $order): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Attendant], true);
    }

    public function cancel(User $user, ServiceOrder $order): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function viewPhoto(User $user, ServiceOrder $order, ServiceOrderPhoto $photo): bool
    {
        return $photo->service_order_id === $order->id && $this->view($user, $order)
            && ($user->role !== UserRole::Customer || $photo->customer_visible);
    }
}
