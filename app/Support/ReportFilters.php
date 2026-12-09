<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReportFilters
{
    public static function references(User $user, string $section, array $filters): array
    {
        $orders = in_array($section, ['orders', 'customers', 'equipment', 'equipment-history'], true);
        $definitions = [];
        if ($orders || in_array($section, ['accounts', 'receivables', 'payables'], true)) {
            $q = DB::table('customers')->select('id', 'name');
            if ($user->role === UserRole::Technician) {
                $q->whereIn('id', DB::table('service_orders')->select('customer_id')->where('assigned_technician_id', $user->id));
            }
            $definitions['customer_id'] = ['Cliente', $q, 'name'];
        }
        if (($orders || $section === 'team') && $user->role !== UserRole::Technician) {
            $definitions['technician_id'] = ['Técnico', DB::table('users')->select('id', 'name')->where(fn ($q) => $q->where('role', 'technician')->orWhereIn('id', DB::table('service_order_assignments')->select('technician_id'))), 'name'];
        }
        if (in_array($section, ['stock', 'movements', 'reservations'], true)) {
            $definitions['product_id'] = ['Produto', DB::table('products')->select('id', 'name'), 'name'];
        }
        if (in_array($section, ['movements', 'reservations'], true)) {
            $definitions['service_order_id'] = ['Ordem de serviço', DB::table('service_orders')->select('id', 'order_number as name')->when($user->role === UserRole::Technician, fn ($q) => $q->where('assigned_technician_id', $user->id)), 'order_number'];
        }
        if (in_array($section, ['financial', 'accounts', 'receivables', 'payables'], true)) {
            $definitions['financial_category_id'] = ['Categoria financeira', DB::table('financial_categories')->select('id', 'name'), 'name'];
        }
        $references = [];
        foreach ($definitions as $name => [$label, $query, $sort]) {
            $references[$name] = ['label' => $label, 'options' => $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) ($filters[$name] ?? 0)])->orderBy($sort)->orderBy('id')->limit(100)->get()];
        }

        return $references;
    }
}
