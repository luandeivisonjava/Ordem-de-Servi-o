<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceOrders\OrderActionRequest;
use App\Http\Requests\ServiceOrders\OrderIndexRequest;
use App\Models\ServiceOrder;
use App\Services\ServiceOrders\OrderQuotes;
use App\Support\FinancialQueries;
use App\Support\ServiceOrderQueries;
use Illuminate\Support\Facades\Gate;

class ServiceOrderController extends Controller
{
    public function index(OrderIndexRequest $request)
    {
        return view('customer.service-orders.index', ['orders' => ServiceOrderQueries::filtered($request->user(), $request->validated())
            ->with('equipment:id,name')->latest('id')->paginate(15)->withQueryString()]);
    }

    public function show(ServiceOrder $serviceOrder)
    {
        Gate::authorize('view', $serviceOrder);

        return view('customer.service-orders.show', [
            'order' => $serviceOrder->load(['equipment:id,name', 'latestQuote.items']),
            'assessment' => $serviceOrder->assessments()->where('customer_visible', true)->latest('id')->first(),
            'photos' => $serviceOrder->photos()->where('customer_visible', true)->get(),
            'histories' => $serviceOrder->statusHistories()->whereNotIn('event_type', ['stock_movement', 'assigned'])->latest('id')->paginate(15, ['*'], 'history_page'),
            'quotes' => $serviceOrder->quotes()->with('items')->orderByDesc('version')->paginate(5, ['*'], 'quote_page'),
            'publicConclusion' => $serviceOrder->completed_at !== null,
            ...FinancialQueries::orderData($serviceOrder),
        ]);
    }

    public function decide(OrderActionRequest $request, ServiceOrder $serviceOrder, OrderQuotes $quotes)
    {
        $quotes->decide($serviceOrder, $request->user(), $request->validated());

        return redirect()->route('portal.service-orders.show', $serviceOrder)->with('status', 'Decisão registrada com sucesso.');
    }
}
