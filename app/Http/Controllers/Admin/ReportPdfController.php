<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportRequest;
use App\Models\FinancialAccount;
use App\Services\Reports\AccountStatement;
use App\Services\Reports\ReportPdf;
use App\Support\ReportSnapshot;
use Illuminate\Http\Request;

class ReportPdfController extends Controller
{
    public function report(ReportRequest $request, ReportPdf $pdf)
    {
        $section = $request->route('section');

        return $pdf->download(fn () => ReportSnapshot::capture($request->user(), $section, $request->validated(), true), 'relatorio-'.$section.'-'.now()->format('Ymd-His').'.pdf');
    }

    public function account(Request $request, FinancialAccount $account, AccountStatement $statement, ReportPdf $pdf)
    {
        return $pdf->download(fn () => $statement->capture($request->user(), $account), 'extrato-conta-'.$account->id.'-'.now()->format('Ymd-His').'.pdf');
    }
}
