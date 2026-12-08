<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\EquipmentCategory;
use App\Models\User;

class EquipmentCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Attendant], true);
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function update(User $user, EquipmentCategory $category): bool
    {
        return $this->create($user);
    }
}
