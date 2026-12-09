<?php

namespace App\Support;

use App\Enums\CustomerStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\ServiceOrderStatusHistory;
use App\Models\ServiceOrderWorkLog;
use App\Models\User;
use App\Services\Team\TeamAssignments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OperationalDashboard
{
    public function data(User $user, array $filters): array
    {
        return ReportSnapshot::read(function () use ($user, $filters) {
            $base = ServiceOrderQueries::filtered($user, []);
            $metrics = [];
            $activities = collect();
            $orders = null;
            $financial = Gate::forUser($user)->allows('viewAny', FinancialAccount::class);
            if ($user->role !== UserRole::Finance) {
                $counts = (clone $base)->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
                $states = match ($user->role) {
                    UserRole::Customer => ['awaiting_approval' => 'Orçamentos aguardando decisão', 'ready_for_delivery' => 'Equipamentos prontos para retirada'],
                    UserRole::Technician => ['in_progress' => 'Minhas ordens em execução', 'approved' => 'Minhas ordens aguardando execução'],
                    default => ['open' => 'Ordens abertas', 'in_progress' => 'Ordens em execução', 'awaiting_approval' => 'Aguardando aprovação', 'approved' => 'Aguardando execução', 'ready_for_delivery' => 'Prontas para retirada'],
                };
                foreach ($states as $state => $label) {
                    $metrics[$label] = (string) ($counts[$state] ?? 0);
                }
                $active = (clone $base)->whereNotIn('status', TeamAssignments::CLOSED);
                $metrics[$user->role === UserRole::Technician ? 'Minhas ordens abertas atribuídas' : 'Atendimentos em andamento'] = (string) (clone $active)->count();
                $metrics['Ordens atrasadas'] = (string) $active->whereNotNull('estimated_completion_at')->where('estimated_completion_at', '<', now())->count();
                $orders = (clone $base)->with(['equipment:id,name', 'customer:id,name', 'assignedTechnician:id,name'])->latest('id')->paginate(5)->withQueryString();
                if ($user->role === UserRole::Technician) {
                    $activities = ServiceOrderWorkLog::where('technician_id', $user->id)->whereIn('service_order_id', (clone $base)->select('id'))->with('serviceOrder:id,order_number')->latest('id')->limit(8)->get();
                } elseif ($user->role !== UserRole::Customer) {
                    $activities = ServiceOrderStatusHistory::whereIn('service_order_id', (clone $base)->select('id'))->with(['serviceOrder:id,order_number', 'changedBy:id,name'])->latest('id')->limit(8)->get();
                }
            }
            if ($user->role === UserRole::Customer) {
                $metrics['Meus equipamentos'] = (string) ($user->customer?->equipments()->count() ?? 0);
                $metrics['Notificações não lidas'] = (string) $user->inbox()->whereNull('read_at')->count();
            }
            if ($user->role === UserRole::Admin || $user->role === UserRole::Viewer) {
                $metrics['Clientes ativos'] = (string) Customer::where('status', CustomerStatus::Active)->count();
                $metrics['Produtos ativos com estoque baixo'] = (string) StockQueries::products(['stock_status' => 'low', 'is_active' => true])->count();
            }
            $cash = null;
            if ($financial) {
                $cash = FinancialQueries::cash($filters, false, 8);
                foreach (['receivable' => 'A receber', 'payable' => 'A pagar'] as $type => $label) {
                    $pending = FinancialQueries::accounts(['type' => $type])->where('status', '!=', 'cancelled')->whereColumn('settled_cents', '<', 'net_cents');
                    $metrics[$label.' · saldo pendente atual'] = Money::format(Money::integer((clone $pending)->sum(DB::raw('net_cents-settled_cents'))));
                    $metrics[$label.' · saldo vencido hoje'] = Money::format(Money::integer($pending->where('due_on', '<', today())->sum(DB::raw('net_cents-settled_cents'))));
                }
                $metrics['Recebimentos líquidos no período'] = Money::format($cash['netReceipts']);
                $metrics['Pagamentos líquidos no período'] = Money::format($cash['netExpenses']);
                $metrics['Fluxo líquido no período'] = Money::format($cash['balance']);
            }

            return compact('metrics', 'orders', 'activities', 'cash');
        });
    }
}
