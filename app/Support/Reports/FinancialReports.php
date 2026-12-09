<?php

namespace App\Support\Reports;

use App\Models\User;
use App\Services\Finance\FinancialService;
use App\Support\FinancialQueries;
use App\Support\Money;
use App\Support\ReportTable;
use Illuminate\Support\Facades\DB;

class FinancialReports
{
    public function __construct(private User $user, private array $filters, private array $period) {}

    public function cash(): ReportTable
    {
        // Reuse the existing ledger's exact settlement/reversal semantics and integer guards.
        $cash = FinancialQueries::cash($this->filters, false, 20);
        $metrics = ['Recebimentos líquidos de estornos' => Money::format($cash['netReceipts']), 'Pagamentos líquidos de estornos' => Money::format($cash['netExpenses']),
            'Entradas efetivas' => Money::format($cash['incoming']), 'Saídas efetivas' => Money::format($cash['outgoing']), 'Fluxo líquido' => Money::format($cash['balance']), 'Caixa acumulado até o fim do período' => Money::format($cash['accumulated'])];
        $obligations = DB::table('financial_accounts')->whereBetween('issued_on', [$this->period[0]->toDateString(), $this->period[1]->toDateString()])->when($this->filters['financial_category_id'] ?? null, fn ($q, $v) => $q->where('financial_category_id', $v));
        foreach (['receivable' => 'A receber', 'payable' => 'A pagar'] as $type => $label) {
            $open = (clone $obligations)->where('type', $type)->where('status', '!=', 'cancelled');
            $metrics[$label.' · saldo de contas emitidas no período'] = Money::format(Money::integer((clone $open)->sum(DB::raw('net_cents-settled_cents'))));
            $metrics[$label.' · vencido hoje'] = Money::format(Money::integer($open->where('due_on', '<', today())->sum(DB::raw('net_cents-settled_cents'))));
        }
        $metrics['Contas canceladas · emitidas no período'] = (string) (clone $obligations)->where('status', 'cancelled')->count();
        $charts = [];
        foreach (['methods' => 'Recebimentos por forma', 'expenseCategories' => 'Despesas por categoria · até 20 maiores', 'daily' => 'Fluxo diário'] as $key => $title) {
            $charts[$title] = $cash[$key]->map(fn ($r) => ['label' => $key === 'methods' ? (FinancialService::METHODS[$r->payment_method] ?? $r->payment_method) : ($key === 'daily' ? $r->day : $r->category_snapshot), 'value' => $r->total, 'display' => Money::format($r->total)])->all();
        }
        $q = FinancialQueries::cashBase($this->filters)->whereBetween('financial_entries.occurred_at', $this->period)->toBase();
        $signed = FinancialQueries::cashExpression();
        $month = OrderReports::month('financial_entries.occurred_at');
        $monthly = (clone $q)->selectRaw("$month AS month, SUM(CASE WHEN ($signed)>0 THEN ($signed) ELSE 0 END) AS incoming, SUM(CASE WHEN ($signed)<0 THEN -($signed) ELSE 0 END) AS outgoing")->groupByRaw($month)->orderBy('month')->get();
        foreach (['incoming' => 'Entradas mensais', 'outgoing' => 'Saídas mensais'] as $key => $title) {
            $charts[$title] = $monthly->map(fn ($r) => ['label' => $r->month, 'value' => Money::integer($r->$key), 'display' => Money::format(Money::integer($r->$key))])->all();
        }
        $query = $q->select('financial_entries.occurred_at', 'financial_entries.account_description_snapshot as description', 'financial_entries.counterparty_snapshot as counterparty', 'a.type', 'financial_entries.kind', 'financial_entries.payment_method', 'financial_entries.amount_cents', 'financial_entries.category_snapshot as category')->orderBy('financial_entries.occurred_at', $this->filters['sort'] ?? 'desc')->orderBy('financial_entries.id', $this->filters['sort'] ?? 'desc');
        $query->selectRaw("CASE WHEN ($signed)>0 THEN ($signed) ELSE 0 END AS incoming_cents, CASE WHEN ($signed)<0 THEN -($signed) ELSE 0 END AS outgoing_cents");

        return new ReportTable($query, ['occurred_at' => ['Data efetiva', 'date'], 'description' => ['Conta'], 'counterparty' => ['Contraparte'], 'type' => ['Tipo', 'account_type'], 'kind' => ['Lançamento', 'kind'], 'payment_method' => ['Forma', 'method'], 'amount_cents' => ['Valor registrado', 'money'], 'incoming_cents' => ['Entrada', 'money'], 'outgoing_cents' => ['Saída', 'money'], 'category' => ['Categoria histórica']], $metrics, $charts, 'Caixa por data efetiva; estornos invertem o sinal. Saldos de obrigações são posições atuais de contas emitidas no período, por categoria; não são filtrados por forma de pagamento. Cancelamentos não apagam movimentos reais anteriores.');
    }

    public function accounts(): ReportTable
    {
        $filters = ['type' => $this->filters['account_type'] ?? null, 'status' => $this->filters['account_status'] ?? null, 'customer_id' => $this->filters['customer_id'] ?? null, 'financial_category_id' => $this->filters['financial_category_id'] ?? null, 'from' => $this->period[0]->toDateString(), 'until' => $this->period[1]->toDateString()];
        $base = FinancialQueries::accounts($filters)->where('financial_accounts.status', '!=', 'cancelled')->toBase();
        $metrics = [];
        foreach (['receivable' => 'Contas a receber', 'payable' => 'Contas a pagar'] as $type => $label) {
            $q = (clone $base)->where('type', $type);
            $metrics[$label.' · saldo atual'] = Money::format(Money::integer((clone $q)->sum(DB::raw('net_cents-settled_cents'))));
            $metrics[$label.' · em atraso hoje'] = Money::format(Money::integer($q->where('due_on', '<', today()->toDateString())->sum(DB::raw('net_cents-settled_cents'))));
        }
        $query = DB::query()->fromSub($base->select('financial_accounts.*'), 'a')->leftJoin('service_orders as o', 'o.id', '=', 'a.service_order_id')->join('financial_categories as fc', 'fc.id', '=', 'a.financial_category_id')
            ->select('a.description', 'a.type', 'a.counterparty_snapshot', 'a.due_on', 'a.status', 'a.original_cents', 'a.discount_cents', 'a.addition_cents', 'a.net_cents', 'a.settled_cents', 'o.order_number', 'fc.name as category')->selectRaw('a.net_cents-a.settled_cents AS balance_cents')
            ->orderBy('a.due_on', $this->filters['sort'] ?? 'desc')->orderBy('a.id', $this->filters['sort'] ?? 'desc');
        $query->selectRaw("CASE WHEN a.net_cents>a.settled_cents AND a.due_on<? THEN 'overdue' ELSE a.status END as display_status", [today()->toDateString()]);

        return new ReportTable($query, ['description' => ['Conta'], 'counterparty_snapshot' => ['Cliente ou fornecedor'], 'type' => ['Tipo', 'account_type'], 'due_on' => ['Vencimento', 'day'], 'original_cents' => ['Original', 'money'], 'discount_cents' => ['Desconto', 'money'], 'addition_cents' => ['Acréscimo', 'money'], 'net_cents' => ['Líquido', 'money'], 'settled_cents' => ['Liquidado', 'money'], 'balance_cents' => ['Saldo atual', 'money'], 'display_status' => ['Situação', 'account_status'], 'order_number' => ['Origem OS · vazio: avulsa'], 'category' => ['Categoria']], $metrics, [], 'Período por vencimento. Saldo atual = líquido − liquidado. Contas canceladas são excluídas. Atraso é avaliado em relação a hoje; não é uma reconstrução do saldo no passado.');
    }
}
