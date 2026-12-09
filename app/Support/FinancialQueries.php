<?php

namespace App\Support;

use App\Models\FinancialAccount;
use App\Models\FinancialEntry;
use App\Models\ServiceOrder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class FinancialQueries
{
    public static function accounts(array $filters)
    {
        return FinancialAccount::query()->with(['category', 'customer:id,name', 'serviceOrder:id,order_number'])
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['financial_category_id'] ?? null, fn ($q, $v) => $q->where('financial_category_id', $v))
            ->when($filters['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->whereRaw("description LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($v)])->orWhereRaw("counterparty_snapshot LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($v)])))
            ->when($filters['status'] ?? null, function ($q, $v) {
                if ($v === 'overdue') {
                    $q->where('status', '!=', 'cancelled')->whereColumn('settled_cents', '<', 'net_cents')->whereDate('due_on', '<', today());
                } else {
                    $q->where('status', $v);
                }
            })
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('due_on', '>=', $v))
            ->when($filters['until'] ?? null, fn ($q, $v) => $q->whereDate('due_on', '<=', $v));
    }

    public static function period(array $filters): array
    {
        [$from,$until] = match ($filters['period'] ?? 'month') {
            'today' => [today(), today()], '7days' => [today()->subDays(6), today()], '30days' => [today()->subDays(29), today()],
            'previous_month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            'custom' => [Carbon::parse($filters['from']), Carbon::parse($filters['until'])], default => [today()->startOfMonth(), today()->endOfMonth()],
        };
        if ($from->diffInDays($until) > 3660) {
            throw ValidationException::withMessages(['until' => 'Selecione no máximo dez anos.']);
        }

        return [$from->startOfDay(), $until->endOfDay()];
    }

    public static function cashExpression(): string
    {
        return "CASE WHEN (a.type = 'receivable' AND financial_entries.kind = 'settlement') OR (a.type = 'payable' AND financial_entries.kind = 'reversal') THEN CAST(amount_cents AS SIGNED) ELSE -CAST(amount_cents AS SIGNED) END";
    }

    public static function cashBase(array $filters)
    {
        return FinancialEntry::join('financial_accounts as a', 'a.id', '=', 'financial_entries.financial_account_id')
            ->when($filters['financial_category_id'] ?? null, fn ($q, $v) => $q->where('a.financial_category_id', $v))
            ->when($filters['payment_method'] ?? null, fn ($q, $v) => $q->where('payment_method', $v));
    }

    public static function cash(array $filters, bool $includeEntries = true, ?int $categoryLimit = null): array
    {
        [$from,$until] = self::period($filters);
        // Original entries remain immutable; reversal contributes inverse cash on its effective date.
        $signed = self::cashExpression();
        $base = self::cashBase($filters);
        $period = (clone $base)->whereBetween('occurred_at', [$from, $until]);
        $totals = (clone $period)->selectRaw("COALESCE(SUM(CASE WHEN ($signed)>0 THEN ($signed) ELSE 0 END),0) AS incoming, COALESCE(SUM(CASE WHEN ($signed)<0 THEN -($signed) ELSE 0 END),0) AS outgoing, COALESCE(SUM(CASE WHEN a.type='payable' THEN -($signed) ELSE 0 END),0) AS net_expenses")->first();
        $daily = (clone $period)->selectRaw("DATE(occurred_at) AS day, SUM($signed) AS total")->groupByRaw('DATE(occurred_at)')->orderBy('day')->get();
        $methods = (clone $period)->where('a.type', 'receivable')->selectRaw("payment_method, SUM(CASE WHEN financial_entries.kind='settlement' THEN CAST(amount_cents AS SIGNED) ELSE -CAST(amount_cents AS SIGNED) END) AS total")->groupBy('payment_method')->get();
        $categories = (clone $period)->where('a.type', 'payable')->selectRaw("category_snapshot, SUM(CASE WHEN financial_entries.kind='settlement' THEN CAST(amount_cents AS SIGNED) ELSE -CAST(amount_cents AS SIGNED) END) AS total")->groupBy('category_snapshot')
            ->when($categoryLimit, fn ($q) => $q->orderByDesc('total')->orderBy('category_snapshot')->limit($categoryLimit))->get();

        foreach ([$daily, $methods, $categories] as $rows) {
            foreach ($rows as $row) {
                $row->total = Money::integer($row->total);
            }
        }
        $incoming = Money::integer($totals->incoming);
        $outgoing = Money::integer($totals->outgoing);

        return ['from' => $from, 'until' => $until, 'incoming' => $incoming, 'outgoing' => $outgoing,
            'netReceipts' => Money::sum($methods->pluck('total')), 'netExpenses' => Money::integer($totals->net_expenses),
            'balance' => $incoming - $outgoing, 'accumulated' => Money::integer((clone $base)->where('occurred_at', '<=', $until)->selectRaw("COALESCE(SUM($signed),0) AS total")->value('total')),
            'daily' => $daily, 'methods' => $methods, 'expenseCategories' => $categories,
            'cashEntries' => $includeEntries ? (clone $period)->select('financial_entries.*')->with(['account', 'performedBy:id,name', 'reversal'])->orderByDesc('occurred_at')->orderByDesc('financial_entries.id')->paginate(20)->withQueryString() : null];
    }

    public static function orderData(ServiceOrder $order): array
    {
        request()->validate(['financial_page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $account = FinancialAccount::where('service_order_id', $order->id)->first();

        return ['financialAccount' => $account, 'financialEntries' => $account?->entries()->with(['reversal', 'performedBy:id,name'])->orderBy('occurred_at')->orderBy('id')->paginate(10, ['*'], 'financial_page')];
    }
}
