<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\FinancialAccount;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\StockBalance;
use Illuminate\Support\Facades\Gate;

class AdminNavigation
{
    public static function items(): array
    {
        $items = [['label' => 'Visão geral', 'href' => route('admin.dashboard'), 'active' => request()->routeIs('admin.dashboard')]];
        if (auth()->user() && ReportAccess::allows(auth()->user(), 'overview')) {
            $items[] = ['label' => 'Relatórios', 'href' => route('admin.reports.index'), 'active' => request()->routeIs('admin.reports.*')];
        }
        if (Gate::allows('viewAny', Employee::class)) {
            $items[] = ['label' => 'Equipe', 'href' => Gate::allows('dashboard', Employee::class) ? route('admin.team.index') : route('admin.team.workload'), 'active' => request()->routeIs('admin.team.*')];
        }
        if (Gate::allows('viewAny', FinancialAccount::class)) {
            $items[] = ['label' => 'Financeiro', 'href' => route('admin.finance.index'), 'active' => request()->routeIs('admin.finance.*')];
        }
        if (Gate::allows('viewAny', StockBalance::class)) {
            $items[] = ['label' => 'Estoque', 'href' => route('admin.stock.index'), 'active' => request()->routeIs('admin.stock.*')];
        }
        if (Gate::allows('viewAny', Service::class)) {
            foreach (['services' => 'Serviços', 'products' => 'Produtos'] as $catalog => $label) {
                $items[] = ['label' => $label, 'href' => route('admin.'.$catalog.'.index'), 'active' => request()->routeIs('admin.'.$catalog.'.*')];
            }
        }
        if (Gate::allows('viewAny', ServiceOrder::class)) {
            $items[] = ['label' => 'Ordens de serviço', 'href' => route('admin.service-orders.index'), 'active' => request()->routeIs('admin.service-orders.*')];
        }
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
