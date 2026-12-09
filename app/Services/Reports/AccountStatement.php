<?php

namespace App\Services\Reports;

use App\Enums\UserRole;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Support\Money;
use App\Support\ReportAccess;
use App\Support\ReportSnapshot;
use App\Support\ReportTable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AccountStatement
{
    public function capture(User $user, FinancialAccount $account): ReportSnapshot
    {
        Gate::forUser($user)->authorize('view', $account);

        return ReportSnapshot::freeze(function () use ($account, $user) {
            $a = FinancialAccount::with(['category', 'serviceOrder'])->findOrFail($account->id);
            $user = ReportAccess::freshActor($user);
            Gate::forUser($user)->authorize('view', $a);
            $totals = $a->entries()->selectRaw("COALESCE(SUM(CASE WHEN kind='settlement' THEN amount_cents ELSE 0 END),0) AS gross, COALESCE(SUM(CASE WHEN kind='reversal' THEN amount_cents ELSE 0 END),0) AS reversed")->first();
            $metrics = ['Conta' => '#'.$a->id, 'Contraparte' => $a->counterparty_snapshot, 'Descrição' => $a->description, 'Categoria' => $a->category->name, 'Origem' => $a->serviceOrder?->order_number ?? 'Conta avulsa', 'Criação' => $a->created_at->format('d/m/Y H:i'), 'Vencimento' => $a->due_on->format('d/m/Y'), 'Situação' => $a->label(), 'Valor original' => Money::format($a->original_cents), 'Descontos' => Money::format($a->discount_cents), 'Acréscimos' => Money::format($a->addition_cents), 'Líquido' => Money::format($a->net_cents), 'Liquidações registradas' => Money::format(Money::integer($totals->gross)), 'Estornos' => Money::format(Money::integer($totals->reversed)), 'Efetivamente liquidado' => Money::format($a->settled_cents), 'Saldo restante' => Money::format($a->balance()), 'Quitação' => $a->status === 'cancelled' ? 'Conta cancelada' : ($a->balance() === 0 ? 'Quitada' : ($a->overdue() ? 'Vencida' : 'Pendente'))];
            $q = DB::table('financial_entries as f')->leftJoin('users as u', 'u.id', '=', 'f.performed_by')->where('f.financial_account_id', $a->id)->select('f.id as _report_id', 'f.id', 'f.occurred_at', 'f.kind', 'f.account_description_snapshot as description', 'f.amount_cents', 'f.payment_method', 'u.name as responsible', 'f.reversal_of_id');
            $metrics['Situação'] = $a->overdue() ? 'Vencida' : $a->label();
            $metrics['Saldo exigível'] = $a->status === 'cancelled' ? Money::format(0) : Money::format($a->balance());
            $t = new ReportTable($q, ['id' => ['Lançamento'], 'occurred_at' => ['Data', 'date'], 'kind' => ['Tipo', 'kind'], 'description' => ['Descrição'], 'amount_cents' => ['Valor', 'money'], 'payment_method' => ['Forma', 'method'], 'responsible' => ['Responsável'], 'reversal_of_id' => ['Original estornado']], $metrics, [], 'Extrato documental desta conta. Estornos preservam os lançamentos originais e reduzem o total efetivamente liquidado. Não substitui o histórico financeiro completo do cliente.');
            $t->cursorKeys = ['occurred_at' => 'asc', '_report_id' => 'asc'];
            if ($user->role !== UserRole::Customer) {
                $history = DB::table('financial_histories as fh')->leftJoin('users as actor', 'actor.id', '=', 'fh.performed_by')->where('fh.financial_account_id', $a->id)->select('fh.id as _report_id', 'fh.created_at', 'fh.event', 'fh.description', 'actor.name as responsible');
                $audit = new ReportTable($history, ['created_at' => ['Data', 'date'], 'event' => ['Evento', 'financial_event'], 'description' => ['Justificativa'], 'responsible' => ['Responsável']], [], [], 'Histórico administrativo da conta. Disponível apenas aos perfis internos já autorizados a consultar esta conta.');
                $audit->cursorKeys = ['created_at' => 'asc', '_report_id' => 'asc'];
                $t->appendices['Histórico administrativo da conta #'.$a->id] = $audit;
            }

            return $t;
        }, 'Extrato de conta financeira #'.$account->id, ['scope' => 'Histórico integral desta conta, sem recorte por período'], true);
    }
}
