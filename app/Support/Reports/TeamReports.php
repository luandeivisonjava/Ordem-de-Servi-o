<?php

namespace App\Support\Reports;

use App\Services\Team\TeamAssignments;
use App\Support\ReportTable;
use Illuminate\Support\Facades\DB;

class TeamReports
{
    public function __construct(private array $filters, private array $period) {}

    public function table(): ReportTable
    {
        // Keep former technicians with assignment history, even after a role change.
        $query = DB::table('users as u')->where(fn ($q) => $q->where('u.role', 'technician')->orWhereExists(fn ($q) => $q->selectRaw('1')->from('service_order_assignments as h')->whereColumn('h.technician_id', 'u.id')))
            ->when($this->filters['technician_id'] ?? null, fn ($q, $v) => $q->where('u.id', $v))->select('u.name');
        $active = fn () => DB::table('service_orders as o')->whereColumn('o.assigned_technician_id', 'u.id')->whereNotIn('o.status', TeamAssignments::CLOSED);
        $query->selectSub($active()->selectRaw('COUNT(*)'), 'active_orders')
            ->selectSub($active()->where('o.status', 'in_progress')->selectRaw('COUNT(*)'), 'execution_orders')
            ->selectSub($active()->where('o.estimated_completion_at', '<', now())->selectRaw('COUNT(*)'), 'overdue_orders');
        $history = DB::table('service_order_assignments as h')->where('h.source', 'assignment')->whereColumn('h.technician_id', 'u.id')->whereBetween('h.started_at', $this->period)->selectRaw('COUNT(DISTINCT h.service_order_id)');
        $query->selectSub($history, 'assigned_period');
        foreach (['completed_at' => 'completed_orders', 'delivered_at' => 'delivered_orders'] as $date => $alias) {
            $events = DB::table('service_orders as o')->where('o.status', '!=', 'cancelled')->whereBetween('o.'.$date, $this->period)
                ->whereExists(AssignmentEvidence::forEvent($date)->whereColumn('h.technician_id', 'u.id')->selectRaw('1'))->selectRaw('COUNT(*)');
            $query->selectSub($events, $alias);
        }
        $duration = DB::table('service_order_work_logs as w')->whereColumn('w.technician_id', 'u.id')->whereBetween('w.work_finished_at', $this->period)->whereColumn('w.work_finished_at', '>=', 'w.work_started_at')
            ->selectRaw('AVG('.OrderReports::minutes('w.work_started_at', 'w.work_finished_at').')');
        $query->selectSub($duration, 'average_minutes')->orderBy('active_orders', $this->filters['sort'] ?? 'desc')->orderBy('u.id');
        $load = DB::query()->fromSub(clone $query, 'workload')->select('name', 'active_orders')->orderByDesc('active_orders')->orderBy('name')->limit(20)->get()->map(fn ($r) => ['label' => $r->name, 'value' => (int) $r->active_orders])->all();
        $unproven = DB::table('service_orders as o')->where('o.status', '!=', 'cancelled')->whereBetween('o.completed_at', $this->period)->whereNotExists(AssignmentEvidence::forEvent('completed_at')->selectRaw('1'))->count();

        return new ReportTable($query, ['name' => ['Profissional'], 'assigned_period' => ['OS atribuídas no período'], 'active_orders' => ['Carga aberta atual'], 'execution_orders' => ['Em execução agora'], 'overdue_orders' => ['Atrasadas agora'], 'completed_orders' => ['Conclusões sob atribuição'], 'delivered_orders' => ['Entregas sob atribuição'], 'average_minutes' => ['Média por atividade finalizada', 'minutes']], ['Conclusões com responsabilidade histórica não comprovada' => (string) $unproven], ['Carga aberta atual · até 20 profissionais' => $load], 'Carga atual exclui concluídas, prontas, entregues e canceladas. Resultados usam a referência da atribuição registrada no evento. Em eventos antigos, somente intervalos comprovados e sem ambiguidade de segundo são elegíveis; referências legadas não comprovam produtividade. Tempo médio representa atividades finalizadas.');
    }
}
