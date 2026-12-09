<?php

namespace App\Support\Reports;

use App\Enums\ServiceOrderPriority;
use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Money;
use App\Support\ReportAccess;
use App\Support\ReportTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class OrderReports
{
    public function __construct(private User $user, private array $filters, private array $period) {}

    public function base(bool $dated = true): Builder
    {
        $q = DB::table('service_orders as o')->when($this->user->role === UserRole::Technician, fn ($q) => $q->where('o.assigned_technician_id', $this->user->id));
        foreach (['status', 'priority', 'service_type', 'customer_id', 'technician_id'] as $field) {
            $q->when($this->filters[$field] ?? null, fn ($q, $v) => $q->where('o.'.($field === 'technician_id' ? 'assigned_technician_id' : $field), $v));
        }
        if ($dated) {
            $q->whereBetween('o.'.($this->filters['date_basis'] ?? 'created_at'), $this->period);
        }

        return $q;
    }

    public static function minutes(string $start, string $end): string
    {
        return DB::getDriverName() === 'sqlite' ? "(julianday($end)-julianday($start))*1440.0" : "TIMESTAMPDIFF(SECOND,$start,$end)/60.0";
    }

    public static function month(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "strftime('%Y-%m',$column)" : "DATE_FORMAT($column,'%Y-%m')";
    }

    public function evolution(): array
    {
        $charts = [];
        foreach (['created_at' => 'Aberturas mensais', 'completed_at' => 'Conclusões mensais'] as $date => $title) {
            $month = self::month('o.'.$date);
            $charts[$title] = $this->base(false)->when($date === 'completed_at', fn ($q) => $q->where('o.status', '!=', 'cancelled'))->whereBetween('o.'.$date, $this->period)->selectRaw("$month AS month, COUNT(*) AS total")->groupByRaw($month)->orderBy('month')->get()->map(fn ($r) => ['label' => $r->month, 'value' => (int) $r->total])->all();
        }

        return $charts;
    }

    public function overview(): ReportTable
    {
        $counts = $this->base()->select('o.status')->selectRaw('COUNT(*) AS total')->groupBy('o.status')->pluck('total', 'status');
        $metrics = ['OS abertas no período' => (string) $counts->sum()];
        foreach (['open', 'under_evaluation', 'awaiting_approval', 'in_progress', 'completed', 'delivered', 'cancelled'] as $status) {
            if (! in_array($status, ['completed', 'delivered', 'cancelled'], true)) {
                $metrics[ServiceOrderStatus::from($status)->label().' · abertas no período'] = (string) ($counts[$status] ?? 0);
            }
        }
        foreach (['completed_at' => 'Conclusões no período', 'delivered_at' => 'Entregas no período'] as $date => $label) {
            $metrics[$label] = (string) $this->base(false)->where('o.status', '!=', 'cancelled')->whereBetween('o.'.$date, $this->period)->count();
        }
        $metrics['Cancelamentos no período'] = (string) DB::table('service_order_status_histories as h')->whereIn('h.service_order_id', $this->base(false)->select('o.id'))->where('h.new_status', 'cancelled')->where('h.event_type', 'transition')->whereBetween('h.created_at', $this->period)->distinct()->count('h.service_order_id');
        if ($this->user->role !== UserRole::Technician) {
            foreach (['customers' => 'Clientes cadastrados no período', 'equipments' => 'Equipamentos cadastrados no período'] as $table => $label) {
                $metrics[$label] = (string) DB::table($table)->whereBetween('created_at', $this->period)->count();
            }
            $metrics['Técnicos ativos · posição atual'] = (string) DB::table('users as u')->join('employees as e', 'e.user_id', '=', 'u.id')->join('technician_profiles as p', 'p.employee_id', '=', 'e.id')->where('u.role', 'technician')->where('u.is_active', true)->where('e.status', 'active')->count();
        }
        // Only approved service lines of orders actually completed in the period.
        $performed = DB::table('service_order_quote_items as i')->join('service_order_quotes as q', 'q.id', '=', 'i.service_order_quote_id')
            ->where('q.status', 'approved')->where('i.item_type', 'service')->whereIn('q.service_order_id', $this->base(false)->where('o.status', '!=', 'cancelled')->whereBetween('o.completed_at', $this->period)->select('o.id'))
            ->whereRaw('q.version = (SELECT MAX(q2.version) FROM service_order_quotes q2 WHERE q2.service_order_id=q.service_order_id AND q2.status=?)', ['approved'])->sum('i.quantity');
        $metrics['Serviços de orçamento concluídos no período'] = (string) Money::integer($performed);
        $metrics['Atividades técnicas finalizadas no período'] = (string) DB::table('service_order_work_logs')->whereIn('service_order_id', $this->base(false)->select('o.id'))->whereBetween('work_finished_at', $this->period)->count();
        $month = self::month('o.created_at');
        $query = $this->base()->selectRaw("$month AS month, COUNT(*) AS total")->groupByRaw($month)->orderBy('month', $this->filters['sort'] ?? 'desc');

        return new ReportTable($query, ['month' => ['Mês de abertura'], 'total' => ['OS abertas']], $metrics, $this->evolution(), 'Os status representam a situação atual das OS abertas no período. Conclusão, entrega e cancelamento usam a data de cada evento. Cadastros usam a data de registro; técnicos ativos representam a posição atual. Serviços orçados em OS concluídas e atividades técnicas finalizadas são apresentados separadamente.');
    }

    public function orders(): ReportTable
    {
        $base = $this->base();
        $total = (clone $base)->count();
        $eligible = (clone $base)->where('o.status', '!=', 'cancelled')->count();
        $finished = (clone $base)->where('o.status', '!=', 'cancelled')->whereNotNull('o.completed_at')->count();
        $cancelled = (clone $base)->where('o.status', 'cancelled')->count();
        $time = (clone $base)->selectRaw('AVG(CASE WHEN o.received_at >= o.created_at THEN '.self::minutes('o.created_at', 'o.received_at')." END) AS attendance, AVG(CASE WHEN o.status != 'cancelled' AND o.completed_at >= o.created_at THEN ".self::minutes('o.created_at', 'o.completed_at').' END) AS completion')->first();
        $metrics = ['Ordens filtradas' => (string) $total, 'Conclusões na coorte' => (string) $finished, 'Entregas na coorte' => (string) (clone $base)->whereNotNull('o.delivered_at')->count(),
            'Elegíveis para conclusão' => (string) $eligible, 'Taxa de conclusão' => self::percent($finished, $eligible), 'Taxa de cancelamento' => self::percent($cancelled, $total),
            'Tempo até recebimento' => self::duration($time->attendance), 'Tempo até conclusão' => self::duration($time->completion)];
        $charts = $this->evolution();
        foreach (['status' => 'Distribuição por status', 'priority' => 'Distribuição por prioridade'] as $field => $title) {
            $charts[$title] = (clone $base)->select('o.'.$field)->selectRaw('COUNT(*) AS total')->groupBy('o.'.$field)->orderBy('o.'.$field)->get()->map(fn ($r) => ['label' => $field === 'status' ? ServiceOrderStatus::from($r->$field)->label() : ServiceOrderPriority::from($r->$field)->label(), 'value' => (int) $r->total])->all();
        }
        $query = $base->join('customers as c', 'c.id', '=', 'o.customer_id')->join('equipments as e', 'e.id', '=', 'o.equipment_id')->leftJoin('users as t', 't.id', '=', 'o.assigned_technician_id')
            ->select('o.order_number', 'c.name as customer', 'e.name as equipment', 'o.service_type', 'o.priority', 'o.status', 'o.created_at', 'o.completed_at', 'o.delivered_at');
        // A technician's report does not select colleague identities or quote values.
        if ($this->user->role !== UserRole::Technician) {
            $query->addSelect('t.name as technician');
        }
        $columns = ['order_number' => ['OS'], 'customer' => ['Cliente da OS'], 'equipment' => ['Equipamento'], 'service_type' => ['Tipo', 'service_type'], 'priority' => ['Prioridade', 'priority'], 'status' => ['Status', 'status'], 'created_at' => ['Abertura', 'date'], 'completed_at' => ['Conclusão', 'date'], 'delivered_at' => ['Entrega', 'date']];
        if ($this->user->role !== UserRole::Technician) {
            $columns['technician'] = ['Responsável atual'];
            $query->selectSub(AssignmentEvidence::forEvent('completed_at')->join('users as proven_technician', 'proven_technician.id', '=', 'h.technician_id')->select('proven_technician.name')->limit(1), 'completion_technician');
            $columns['completion_technician'] = ['Responsável comprovado na conclusão'];
        }
        if (ReportAccess::orderMoney($this->user)) {
            $query->selectSub(DB::table('service_order_quotes as q')->selectRaw('CAST(ROUND(q.total * 100, 0) AS SIGNED)')->whereColumn('q.service_order_id', 'o.id')->where('q.status', 'approved')->orderByDesc('q.version')->limit(1), 'approved_cents');
            $columns['approved_cents'] = ['Orçamento aprovado', 'money'];
        }

        return new ReportTable($query->orderBy('o.'.($this->filters['date_basis'] ?? 'created_at'), $this->filters['sort'] ?? 'desc')->orderBy('o.id', $this->filters['sort'] ?? 'desc'), $columns, $metrics, $charts, 'Conclusão = concluídas não canceladas / ordens não canceladas. Cancelamento = canceladas / todas as ordens filtradas. Médias até conclusão excluem canceladas. Atendimento mede abertura até recebimento. Os gráficos mensais usam a data de cada evento; orçamento aprovado é separado do dinheiro recebido.');
    }

    public static function duration(mixed $minutes): string
    {
        return $minutes === null ? 'Sem registros' : number_format((float) $minutes, 1, ',', '.').' min';
    }

    public function equipmentHistory(): ReportTable
    {
        $q = $this->base()->join('customers as c', 'c.id', '=', 'o.customer_id')->join('equipments as e', 'e.id', '=', 'o.equipment_id')->leftJoin('equipment_categories as ec', 'ec.id', '=', 'e.equipment_category_id')
            ->select('o.order_number', 'c.name as customer', 'e.name as equipment', 'ec.name as category', 'e.brand', 'e.model', 'e.serial_number', 'o.status', 'o.created_at', 'o.completed_at', 'o.delivered_at')
            ->orderBy('o.'.($this->filters['date_basis'] ?? 'created_at'), $this->filters['sort'] ?? 'desc')->orderBy('o.id', $this->filters['sort'] ?? 'desc');

        return new ReportTable($q, ['order_number' => ['OS'], 'customer' => ['Cliente histórico da OS'], 'equipment' => ['Equipamento'], 'category' => ['Categoria'], 'brand' => ['Marca'], 'model' => ['Modelo'], 'serial_number' => ['Número de série'], 'status' => ['Status', 'status'], 'created_at' => ['Abertura', 'date'], 'completed_at' => ['Conclusão', 'date'], 'delivered_at' => ['Entrega', 'date']], [], [], 'O cliente pertence ao atendimento histórico, inclusive após transferência. Características do equipamento refletem o cadastro atual.');
    }

    public static function percent(int $part, int $total): string
    {
        return $total ? number_format($part * 100 / $total, 1, ',', '.').'%' : '0,0%';
    }

    public function ranking(string $section): ReportTable
    {
        $base = $this->base();
        $isCustomer = $section === 'customers';
        $query = $base->join('customers as c', 'c.id', '=', 'o.customer_id')->join('equipments as e', 'e.id', '=', 'o.equipment_id')->leftJoin('equipment_categories as ec', 'ec.id', '=', 'e.equipment_category_id');
        $fields = $isCustomer ? ['c.id', 'c.name'] : ['e.id', 'e.name', 'e.brand', 'ec.name as category'];
        $groups = $isCustomer ? ['c.id', 'c.name'] : ['e.id', 'e.name', 'e.brand', 'ec.name'];
        $query->select($fields)->selectRaw("COUNT(*) AS total, SUM(CASE WHEN o.service_type IN ('repair','maintenance','warranty') THEN 1 ELSE 0 END) AS maintenance_count")->groupBy($groups);
        $metrics = ['Ordens no período' => (string) $this->base()->count(), 'Recorrentes · duas ou mais OS no período' => (string) DB::query()->fromSub(clone $query, 'r')->where('total', '>=', 2)->count()];
        $charts = [];
        if (! $isCustomer) {
            foreach (['e.brand' => 'Atendimentos por marca', 'ec.name' => 'Atendimentos por categoria'] as $field => $title) {
                $charts[$title] = $this->base()->join('equipments as e', 'e.id', '=', 'o.equipment_id')->leftJoin('equipment_categories as ec', 'ec.id', '=', 'e.equipment_category_id')->selectRaw("COALESCE($field, 'Não informado') AS label, COUNT(*) AS total")->groupBy($field)->orderByDesc('total')->orderBy($field)->limit(20)->get()->map(fn ($r) => ['label' => $r->label, 'value' => (int) $r->total])->all();
            }
        }
        $columns = ['name' => [$isCustomer ? 'Cliente histórico da OS' : 'Equipamento'], 'total' => ['Atendimentos no período'], 'maintenance_count' => ['Reparo, manutenção e garantia']];
        if (! $isCustomer) {
            $columns += ['brand' => ['Marca atual'], 'category' => ['Categoria atual']];
            $query->selectRaw('COUNT(DISTINCT o.customer_id) AS historical_customers');
            $columns['historical_customers'] = ['Clientes distintos nas OS'];
            $metrics['Equipamentos com retorno para manutenção'] = (string) DB::query()->fromSub(clone $query, 'r')->where('maintenance_count', '>=', 2)->count();
        }

        return new ReportTable($query->orderBy('total', $this->filters['sort'] ?? 'desc')->orderBy($isCustomer ? 'c.id' : 'e.id'), $columns, $metrics, $charts, 'Recorrência significa pelo menos duas OS no período filtrado. Cada atendimento pertence ao cliente registrado na OS, inclusive após transferência do equipamento. Marca e categoria refletem o cadastro atual. Retornos para manutenção contam OS de reparo, manutenção ou garantia; a repetição não comprova defeito no serviço anterior.');
    }
}
