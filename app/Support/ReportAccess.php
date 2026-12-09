<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Models\ServiceOrder;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ReportAccess
{
    public static function freshActor(User $user): User
    {
        $current = User::with(['employee', 'customer'])->find($user->id);
        abort_unless($current && $current->canAccessSystem() && $current->access_version === $user->access_version, 403);

        return $current;
    }

    public const SECTIONS = ['overview' => 'Visão gerencial', 'orders' => 'Ordens de serviço', 'financial' => 'Financeiro e fluxo de caixa', 'accounts' => 'Contas e vencimentos', 'receivables' => 'Contas a receber', 'payables' => 'Contas a pagar', 'stock' => 'Posição de estoque', 'movements' => 'Movimentações', 'reservations' => 'Reservas ativas', 'team' => 'Equipe', 'customers' => 'Clientes', 'equipment' => 'Equipamentos', 'equipment-history' => 'Histórico de equipamentos'];

    public static function allows(User $user, string $section): bool
    {
        $gate = Gate::forUser($user);

        return $user->role !== UserRole::Customer && match ($section) {
            'overview', 'orders' => $gate->allows('viewAny', ServiceOrder::class),
            'financial', 'accounts','receivables','payables' => $gate->allows('viewAny', FinancialAccount::class),
            'stock', 'movements', 'reservations' => $gate->allows('viewAny', StockBalance::class),
            'team' => $gate->allows('viewAny', Employee::class),
            'customers', 'equipment','equipment-history' => $gate->allows('viewAny', Customer::class),
            default => false,
        };
    }

    public static function sections(User $user): array
    {
        return array_filter(self::SECTIONS, fn ($section) => self::allows($user, $section), ARRAY_FILTER_USE_KEY);
    }

    public static function orderMoney(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Attendant, UserRole::Finance, UserRole::Viewer], true);
    }
}
