<?php

namespace App\Policies;

use App\Enums\UserRole as Role;
use App\Models\User;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Attendant, Role::Viewer], true);
    }

    public function manage(User $user): bool
    {
        return $user->role === Role::Admin;
    }

    public function dashboard(User $user): bool
    {
        return in_array($user->role, [Role::Admin, Role::Attendant], true);
    }
}
