<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportRequest;
use App\Support\FinancialQueries;
use App\Support\ReportAccess;
use App\Support\ReportCsv;
use App\Support\ReportFilters;
use App\Support\ReportQueries;
use App\Support\ReportSnapshot;

class ReportController extends Controller
{
    public function index(ReportRequest $request)
    {
        $section = $request->route('section', 'overview');
        $filters = $request->validated();
        $period = FinancialQueries::period($filters);
        [$table,$rows] = ReportSnapshot::read(function () use ($request, $section, $filters, $period) {
            $table = ReportQueries::table(ReportAccess::freshActor($request->user()), $section, [...$filters, 'period' => 'custom', 'from' => $period[0]->toDateString(), 'until' => $period[1]->toDateString()]);

            return [$table, $table->query->paginate((int) ($filters['per_page'] ?? 15))->appends($filters)];
        });

        return response()->view('admin.reports.index', ['section' => $section, 'sections' => ReportAccess::sections($request->user()), 'table' => $table, 'rows' => $rows, 'filters' => $filters, 'period' => $period, 'references' => ReportFilters::references($request->user(), $section, $filters)])
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    public function export(ReportRequest $request)
    {
        $section = $request->route('section');
        $table = ReportSnapshot::capture($request->user(), $section, $request->validated());

        return response()->streamDownload(function () use ($table) {
            try {
                ReportCsv::stream($table);
            } finally {
                $table->close();
            }
        }, 'relatorio-'.$section.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
