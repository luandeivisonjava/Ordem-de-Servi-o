<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Team\TeamAssignments;

class TeamQueries
{
    public static function employees(array $filters)
    {
        return Employee::with(['user:id,name,email,phone,role,is_active', 'technicianProfile.specialties'])
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->whereRaw("employee_code LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($v)])->orWhereHas('user', fn ($q) => self::search($q, $v))))
            ->when($filters['role'] ?? null, fn ($q, $v) => $q->whereHas('user', fn ($q) => $q->where('role', $v)))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v));
    }

    public static function search($query, string $text): void
    {
        $query->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($text)])->orWhereRaw("email LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($text)]));
    }

    public static function workload(array $filters)
    {
        $active = fn ($q) => $q->whereNotIn('status', TeamAssignments::CLOSED)
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($filters['until'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'));

        return User::where('role', 'technician')->with(['employee.technicianProfile.specialties'])
            ->when($filters['technician_id'] ?? null, fn ($q, $v) => $q->whereKey($v))
            ->when($filters['specialty_id'] ?? null, fn ($q, $v) => $q->whereHas('employee.technicianProfile.specialties', fn ($q) => $q->where('technical_specialties.id', $v)))
            ->when($filters['availability'] ?? null, function ($q, $v) {
                if ($v === 'available') {
                    $q->where('is_active', true)->whereHas('employee', fn ($q) => $q->where('status', 'active')->whereHas('technicianProfile', fn ($q) => $q->where('is_available', true)));
                } else {
                    $q->where(fn ($q) => $q->where('is_active', false)->orWhereDoesntHave('employee', fn ($q) => $q->where('status', 'active')->whereHas('technicianProfile', fn ($q) => $q->where('is_available', true))));
                }
            })
            ->withCount(['assignedServiceOrders as active_orders' => $active,
                'assignedServiceOrders as evaluation_orders' => fn ($q) => $active($q)->where('status', 'under_evaluation'),
                'assignedServiceOrders as execution_orders' => fn ($q) => $active($q)->where('status', 'in_progress'),
                'assignedServiceOrders as quality_orders' => fn ($q) => $active($q)->where('status', 'quality_check'),
                'assignedServiceOrders as overdue_orders' => fn ($q) => $active($q)->whereNotNull('estimated_completion_at')->where('estimated_completion_at', '<', now())])->orderBy('name')->orderBy('id');
    }

    public static function assignmentData(ServiceOrder $order): array
    {
        request()->validate(['assignment_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);

        return ['assignments' => $order->assignments()->with(['technician:id,name', 'previousTechnician:id,name', 'assignedBy:id,name'])->latest('id')->paginate(10, ['*'], 'assignment_page')];
    }
}
