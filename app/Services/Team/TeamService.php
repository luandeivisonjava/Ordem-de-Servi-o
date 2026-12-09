<?php

namespace App\Services\Team;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\TeamHistory;
use App\Models\TechnicalSpecialty;
use App\Models\User;
use App\Services\Auth\PasswordResetRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TeamService
{
    public function ensure(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['team' => $message]);
        }
    }

    public function securityLock(): void
    {
        DB::table('team_security_locks')->where('name', 'accounts')->lockForUpdate()->firstOrFail();
    }

    public function history(User $target, User $actor, string $event, string $reason): void
    {
        $target->load(['employee.technicianProfile.specialties']);
        TeamHistory::create(['user_id' => $target->id, 'performed_by' => $actor->id, 'event' => $event, 'reason' => $reason,
            'snapshot' => ['name' => $target->name, 'email' => $target->email, 'phone' => $target->phone, 'role' => $target->role->value, 'is_active' => $target->is_active,
                'employee' => $target->employee?->only(['employee_code', 'mobile', 'job_title', 'department', 'hire_date', 'notes', 'status']),
                'technician' => $target->employee?->technicianProfile?->only(['technical_description', 'service_capacity', 'is_available', 'notes']),
                'specialties' => $target->employee?->technicianProfile?->specialties->pluck('name')->all()], 'created_at' => now()]);
    }

    public function save(User $actor, array $data, ?User $target = null): User
    {
        $data['email'] = Str::lower(trim($data['email']));
        $data['employee_code'] = Str::upper(trim($data['employee_code']));
        Gate::forUser($actor)->authorize('manage', Employee::class);

        return DB::transaction(function () use ($actor, $data, $target) {
            $this->securityLock();
            $actor = User::with('employee')->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('manage', Employee::class);
            $this->ensure($actor->canAccessSystem(), 'O administrador precisa estar ativo.');
            $oldRole = null;
            $oldActive = null;
            $oldStatus = null;
            $oldEmail = null;
            if ($target) {
                $target = User::with('employee')->lockForUpdate()->findOrFail($target->id);
                $this->ensure($target->role !== UserRole::Customer, 'Contas de clientes pertencem ao fluxo público e não podem ser convertidas ou editadas por este módulo.');
                $oldRole = $target->role;
                $oldActive = $target->is_active;
                $oldStatus = $target->employee?->status;
                $oldEmail = $target->email;
                $this->ensure($actor->id !== $target->id || $data['role'] === $target->role->value, 'Não é permitido alterar o próprio perfil.');
                if ($oldRole === UserRole::Technician && $data['role'] !== 'technician') {
                    $this->ensure($target->assignedServiceOrders()->whereNotIn('status', TeamAssignments::CLOSED)->select('id')->lockForUpdate()->first() === null, 'Transfira as OS ativas antes de retirar o perfil técnico.');
                }
            } else {
                $target = new User;
                $target->password = Str::password(48);
            }
            $this->ensure(in_array($data['role'], UserRole::staffValues(), true), 'Selecione um perfil interno válido.');
            $this->ensure(! empty($data['confirmed']) && trim($data['reason'] ?? '') !== '', 'Confirme a operação e informe o motivo.');
            $this->ensure(! User::where('email', $data['email'])->when($target->exists, fn ($q) => $q->whereKeyNot($target->id))->exists(), 'E-mail já cadastrado.');
            $this->ensure(! Employee::where('employee_code', $data['employee_code'])->when($target->employee, fn ($q) => $q->where('user_id', '!=', $target->id))->exists(), 'Código de funcionário já utilizado.');
            $target->fill(collect($data)->only(['name', 'email', 'phone'])->all());
            $target->role = UserRole::from($data['role']);
            $target->is_active = (bool) $data['is_active'];
            $accessChanged = $target->exists && ($oldRole !== $target->role || $oldActive !== $target->is_active || $oldStatus !== $data['status'] || $oldEmail !== $target->email);
            if ($accessChanged) {
                $target->access_version++;
                $target->remember_token = Str::random(60);
            }
            $target->save();
            $employee = $target->employee ?? new Employee;
            $employee->fill(collect($data)->only($employee->getFillable())->all());
            $employee->user_id = $target->id;
            $employee->save();
            if ($target->role === UserRole::Technician) {
                $specialties = TechnicalSpecialty::whereIn('id', $data['specialty_ids'] ?? [])->orderBy('id')->lockForUpdate()->get();
                $this->ensure($specialties->isNotEmpty() && $specialties->count() === count(array_unique($data['specialty_ids'] ?? [])) && $specialties->every(fn ($s) => $s->is_active), 'Selecione especialidades ativas válidas.');
                $profile = $employee->technicianProfile()->firstOrNew();
                $profile->fill(collect($data)->only(['technical_description', 'service_capacity', 'is_available'])->all());
                $profile->notes = $data['technician_notes'] ?? null;
                $profile->save();
                $profile->specialties()->sync($specialties->modelKeys());
            }
            $activeAdmins = User::where('role', 'admin')->where('is_active', true)->where(fn ($q) => $q->whereDoesntHave('employee')->orWhereHas('employee', fn ($q) => $q->where('status', 'active')))->count();
            $this->ensure($activeAdmins > 0, 'Não é permitido remover, suspender ou inativar o último administrador ativo.');
            if ($accessChanged) {
                DB::table('password_reset_tokens')->whereIn('email', array_unique([$oldEmail, $target->email]))->delete();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $target->id)->delete();
                }
            }
            $this->history($target, $actor, $oldRole === null ? 'created' : 'updated', $data['reason']);

            return $target->refresh();
        }, 3);
    }

    public function resetPassword(User $actor, User $target, string $reason): void
    {
        Gate::forUser($actor)->authorize('manage', Employee::class);
        $this->ensure($target->role !== UserRole::Customer && $target->canAccessSystem(), 'Selecione uma conta interna ativa.');
        $sent = app(PasswordResetRequests::class)->request($target, $actor, $reason);
        $this->ensure($sent, 'Não foi possível concluir a solicitação de redefinição. Confira o histórico e aguarde antes de tentar novamente.');
    }
}
