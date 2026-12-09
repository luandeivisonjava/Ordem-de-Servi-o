<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ServiceOrderQueries
{
    public static function filtered(User $user, array $filters): Builder
    {
        $query = ServiceOrder::query();
        if ($user->role === UserRole::Customer) {
            $query->where('customer_id', $user->customer?->id ?? -1);
        }
        if ($user->role === UserRole::Technician) {
            $query->where('assigned_technician_id', $user->id);
        }
        if (! empty($filters['search'])) {
            $term = EquipmentFields::literalSearch($filters['search']);
            $query->where(fn ($query) => $query->whereRaw("order_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereHas('customer', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [$term]))
                ->orWhereHas('equipment', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [$term])));
        }
        foreach (['status', 'priority'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['technician_id'])) {
            $query->where('assigned_technician_id', $filters['technician_id']);
        }
        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (! empty($filters['until'])) {
            $query->where('created_at', '<=', $filters['until'].' 23:59:59');
        }

        return $query;
    }
}
