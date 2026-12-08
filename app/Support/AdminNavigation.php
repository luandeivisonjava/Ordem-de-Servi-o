<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use Illuminate\Support\Facades\Gate;

class AdminNavigation
{
    public static function items(): array
    {
        $items = [['label' => 'Visão geral', 'href' => route('admin.dashboard'), 'active' => request()->routeIs('admin.dashboard')]];
        if (Gate::allows('viewAny', Customer::class)) {
            $items[] = ['label' => 'Clientes', 'href' => route('admin.customers.index'), 'active' => request()->routeIs('admin.customers.*')];
        }
        if (Gate::allows('viewAny', Equipment::class)) {
            $items[] = ['label' => 'Equipamentos', 'href' => route('admin.equipments.index'), 'active' => request()->routeIs('admin.equipments.*')];
        }
        if (Gate::allows('viewAny', EquipmentCategory::class)) {
            $items[] = ['label' => 'Categorias', 'href' => route('admin.equipment-categories.index'), 'active' => request()->routeIs('admin.equipment-categories.*')];
        }

        return $items;
    }
}
