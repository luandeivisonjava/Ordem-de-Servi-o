<?php

namespace App\Services\Notifications;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\FinancialAccount;
use App\Models\InternalNotification;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InternalNotifications
{
    public const KINDS = ['general' => 'Geral', 'service_order' => 'Ordem de serviço', 'quote' => 'Orçamento', 'equipment' => 'Equipamento', 'account' => 'Financeiro', 'product' => 'Estoque'];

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
        $model = $this->referenceModel($kind);

        return $this->referenceTarget($user, $data, $model && is_numeric($id) && (int) $id > 0 ? $model::find($id) : null);
    }

    public function present(User $user, Collection $notifications): Collection
    {
        $user->loadMissing(['customer', 'employee']);
        $references = [];
        foreach ($notifications as $notification) {
            $data = $notification->data;
            $model = $this->referenceModel($data['kind'] ?? null);
            $id = $data['entity_id'] ?? null;
            if ($model && is_numeric($id) && (int) $id > 0) {
                $references[$model][] = $id;
            }
        }
        foreach ($references as $model => $ids) {
            $references[$model] = $model::whereKey(array_unique($ids))->get()->keyBy('id');
        }

        return $notifications->map(function ($notification) use ($user, $references) {
            $item = clone $notification;
            $data = $item->data;
            $model = $this->referenceModel($data['kind'] ?? null);
            $subject = $model ? ($references[$model][$data['entity_id'] ?? 0] ?? null) : null;
            $item->reference_available = $this->referenceTarget($user, $data, $subject) !== null;
            if (! $item->reference_available) {
                $item->data = ['title' => 'Notificação indisponível', 'message' => 'O conteúdo desta notificação não está disponível para o seu acesso atual.'];
            }

            return $item;
        });
    }

    private function referenceModel(?string $kind): ?string
    {
        return match ($kind) {
            'service_order', 'quote' => ServiceOrder::class,
            'account' => FinancialAccount::class,
            'product' => Product::class,
            'equipment' => Equipment::class,
            default => null,
        };
    }

    private function referenceTarget(User $user, array $data, ?object $subject): ?string
    {
        $kind = $data['kind'] ?? null;
        if ($kind === 'general') {
            return route($user->role->dashboardRoute());
        }
        if (! $subject) {
            return null;
        }
        if (in_array($kind, ['service_order', 'quote'], true)) {
            $order = $subject;

            return $order && Gate::forUser($user)->allows('view', $order)
                ? route($user->role === UserRole::Customer ? 'portal.service-orders.show' : 'admin.service-orders.show', $order) : null;
        }
        if ($kind === 'account') {
            $account = $subject;

            return $account && Gate::forUser($user)->allows('view', $account)
                ? route($user->role === UserRole::Customer ? 'portal.finance.show' : 'admin.finance.accounts.show', $account) : null;
        }
        if ($kind === 'product') {
            $product = $subject;

            return $product && Gate::forUser($user)->allows('manage', StockBalance::class)
                ? route('admin.stock.products.show', $product) : null;
        }
        if ($kind === 'equipment') {
            $equipment = $subject;
            $allowed = $equipment && ($user->role === UserRole::Customer
                ? $user->customer?->id === $equipment->customer_id : Gate::forUser($user)->allows('view', $equipment));

            return $allowed ? route($user->role === UserRole::Customer ? 'portal.equipments.show' : 'admin.equipments.show', $equipment) : null;
        }

        return null;
    }
}
