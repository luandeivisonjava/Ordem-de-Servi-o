<?php

namespace App\Services\Notifications;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\FinancialAccount;
use App\Models\InternalNotification;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InternalNotifications
{
    public const KINDS = ['general' => 'Geral', 'service_order' => 'Ordem de serviço', 'quote' => 'Orçamento', 'equipment' => 'Equipamento', 'account' => 'Financeiro'];

    // Explicit publishing boundary only. No observer, automatic dispatch or public creation endpoint.
    public function record(User $recipient, array $data): InternalNotification
    {
        $data = Validator::make($data, [
            'origin_key' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'entity_id' => ['nullable', 'required_unless:kind,general', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:160'], 'message' => ['required', 'string', 'max:2000'],
        ])->validate();
        $recipient = User::with(['customer', 'employee'])->findOrFail($recipient->id);
        abort_unless($recipient->canAccessSystem() && $this->target($recipient, $data) !== null, 403);
        try {
            return $recipient->inbox()->firstOrCreate(['origin_key' => $data['origin_key']], [
                'id' => (string) Str::uuid(), 'type' => InternalNotification::class, 'data' => $data,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $recipient->inbox()->where('origin_key', $data['origin_key'])->firstOrFail();
        }
    }

    public function target(User $user, array $data): ?string
    {
        $kind = $data['kind'] ?? null;
        $id = $data['entity_id'] ?? null;
        if ($kind === 'general') {
            return route($user->role->dashboardRoute());
        }
        if (! is_numeric($id) || (int) $id < 1) {
            return null;
        }
        if (in_array($kind, ['service_order', 'quote'], true)) {
            $order = ServiceOrder::find($id);

            return $order && Gate::forUser($user)->allows('view', $order)
                ? route($user->role === UserRole::Customer ? 'portal.service-orders.show' : 'admin.service-orders.show', $order) : null;
        }
        if ($kind === 'account') {
            $account = FinancialAccount::find($id);

            return $account && Gate::forUser($user)->allows('view', $account)
                ? route($user->role === UserRole::Customer ? 'portal.finance.show' : 'admin.finance.accounts.show', $account) : null;
        }
        if ($kind === 'equipment') {
            $equipment = Equipment::find($id);
            $allowed = $equipment && ($user->role === UserRole::Customer
                ? $user->customer?->id === $equipment->customer_id : Gate::forUser($user)->allows('view', $equipment));

            return $allowed ? route($user->role === UserRole::Customer ? 'portal.equipments.show' : 'admin.equipments.show', $equipment) : null;
        }

        return null;
    }
}
