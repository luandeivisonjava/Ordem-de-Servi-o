<?php

namespace App\Support;

use App\Models\User;
use App\Support\Reports\FinancialReports;
use App\Support\Reports\OrderReports;
use App\Support\Reports\StockReports;
use App\Support\Reports\TeamReports;

class ReportQueries
{
    public static function table(User $user, string $section, array $filters): ReportTable
    {
        abort_unless(ReportAccess::allows($user, $section), 403);
        $period = FinancialQueries::period($filters);
        $filters = [...$filters, 'period' => 'custom', 'from' => $period[0]->toDateString(), 'until' => $period[1]->toDateString()];
        if (in_array($section, ['receivables', 'payables'], true)) {
            $filters['account_type'] = $section === 'receivables' ? 'receivable' : 'payable';
        }
        $orders = new OrderReports($user, $filters, $period);
        $stock = new StockReports($user, $filters, $period);
        $finance = new FinancialReports($user, $filters, $period);

        $table = match ($section) {
            'overview' => $orders->overview(), 'orders' => $orders->orders(), 'customers', 'equipment' => $orders->ranking($section),
            'financial' => $finance->cash(), 'accounts','receivables','payables' => $finance->accounts(), 'equipment-history' => $orders->equipmentHistory(),
            'stock' => $stock->stock(), 'movements' => $stock->movements(), 'reservations' => $stock->reservations(),
            'team' => (new TeamReports($filters, $period))->table(),
        };
        $direction = $filters['sort'] ?? 'desc';
        $first = match ($section) {
            'overview' => 'month', 'orders' => $filters['date_basis'] ?? 'created_at', 'financial','movements' => 'occurred_at',
            'accounts','receivables','payables' => 'due_on', 'stock' => 'movements_count', 'reservations' => 'created_at', 'team' => 'active_orders','equipment-history' => $filters['date_basis'] ?? 'created_at', default => 'total',
        };
        $table->cursorKeys = [$first => $direction];
        if ($section !== 'overview') {
            $id = match ($section) {
                'orders','equipment-history' => 'o.id', 'financial' => 'financial_entries.id', 'accounts','receivables','payables' => 'a.id', 'stock' => 'products.id', 'movements' => 'stock_movements.id', 'reservations' => 'stock_reservations.id', 'team' => 'u.id', 'customers' => 'c.id', 'equipment' => 'e.id'
            };
            $table->query->addSelect($id.' as _report_id');
            $table->cursorKeys['_report_id'] = in_array($section, ['stock', 'team', 'customers', 'equipment'], true) ? 'asc' : $direction;
        }

        return $table;
    }
}
