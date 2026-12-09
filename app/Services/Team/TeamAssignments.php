<?php

namespace App\Services\Team;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\ServiceOrder;
use App\Models\TechnicianProfile;
use App\Models\User;
use App\Services\ServiceOrders\OrderWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TeamAssignments
{
    public const CLOSED = ['completed', 'ready_for_delivery', 'delivered', 'cancelled'];

    public static function eligible()
    {
        return User::where('role', 'technician')->where('is_active', true)
            ->whereHas('employee', fn ($q) => $q->where('status', 'active')->whereHas('technicianProfile', fn ($q) => $q->where('is_available', true)));
    }

    public function assign(ServiceOrder $order, User $actor, array $data): ServiceOrder
    {
        $expected = (int) ($data['assignment_version'] ?? $order->assignment_version ?? 0);

        return DB::transaction(function () use ($order, $actor, $data, $expected) {
            $order = ServiceOrder::lockForUpdate()->findOrFail($order->id);
            $actor = User::with('employee')->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('assign', $order);
            $rules = app(OrderWorkflow::class);
            $rules->ensure($actor->canAccessSystem(), 'Conta responsável inativa.');
            $rules->ensure(! in_array($order->status->value, ['delivered', 'cancelled'], true), 'Não é possível atribuir uma OS encerrada.');
            $rules->ensure((int) $order->assignment_version === $expected, 'A atribuição foi alterada por outro usuário. Atualize a OS antes de continuar.');
            $id = isset($data['assigned_technician_id']) ? (int) $data['assigned_technician_id'] : null;
            if (! $id) {
                Gate::forUser($actor)->authorize('manage', Employee::class);
            }
            $rules->ensure($id !== $order->assigned_technician_id, 'Selecione um responsável diferente do atual.');
            $rules->ensure(trim($data['notes'] ?? '') !== '', 'Informe a justificativa da atribuição.');
            $override = false;
            if ($id) {
                $tech = User::lockForUpdate()->findOrFail($id);
                $employee = Employee::where('user_id', $id)->lockForUpdate()->first();
                $profile = $employee ? TechnicianProfile::where('employee_id', $employee->id)->lockForUpdate()->first() : null;
                $rules->ensure($tech->role === UserRole::Technician && $tech->is_active && $employee?->status === 'active' && $profile !== null, 'Selecione um técnico com conta e cadastro profissional ativos.');
                if (! $profile->is_available) {
                    $rules->ensure($actor->role === UserRole::Admin && ! empty($data['availability_override']) && trim($data['override_reason'] ?? '') !== '', 'Técnico indisponível. Exceção exige administrador, confirmação e justificativa própria.');
                    $override = true;
                }
            }
            $now = now();
            $order->assignments()->whereNotNull('active_service_order_id')->update(['ended_at' => $now, 'active_service_order_id' => null]);
            $previous = $order->assigned_technician_id;
            $order->assigned_technician_id = $id;
            $order->assignment_version++;
            $order->save();
            $notes = $data['notes'].($override ? ' Exceção de disponibilidade: '.$data['override_reason'] : '');
            $order->assignments()->create(['previous_technician_id' => $previous, 'technician_id' => $id, 'assigned_by' => $actor->id, 'started_at' => $now, 'ended_at' => $id ? null : $now, 'active_service_order_id' => $id ? $order->id : null, 'notes' => $notes, 'availability_override' => $override]);
            app(OrderWorkflow::class)->event($order, $actor, $order->status, 'assigned', $notes);

            return $order->refresh();
        }, 3);
    }
}
