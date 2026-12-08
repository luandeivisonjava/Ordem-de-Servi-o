<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\User;

class EquipmentPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Attendant, UserRole::Finance, UserRole::Viewer], true);
    }

    public function view(User $user, Equipment $equipment): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Attendant], true);
    }

    public function update(User $user, Equipment $equipment): bool
    {
        return $this->create($user);
    }

    public function transfer(User $user, Equipment $equipment): bool
    {
        return $user->role === UserRole::Admin;
    }
}
