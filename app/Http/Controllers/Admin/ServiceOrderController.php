<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceOrders\OrderActionRequest;
use App\Http\Requests\ServiceOrders\OrderIndexRequest;
use App\Http\Requests\ServiceOrders\OrderStoreRequest;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\ServiceOrders\OrderQuotes;
use App\Services\ServiceOrders\OrderReceipt;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Team\TeamAssignments;
use App\Support\EquipmentFields;
use App\Support\EquipmentOptions;
use App\Support\FinancialQueries;
use App\Support\ServiceOrderQueries;
use App\Support\StockQueries;
use App\Support\TeamQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ServiceOrderController extends Controller
{
    public function index(OrderIndexRequest $request)
    {
        $filters = $request->validated();
        $query = ServiceOrderQueries::filtered($request->user(), $filters);

        return view('admin.service-orders.index', [
            'orders' => $query->with(['customer:id,name', 'equipment:id,name', 'assignedTechnician:id,name'])
                ->orderBy('created_at', ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc')->orderBy('id', ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc')->paginate(15)->withQueryString(),
            'counts' => ServiceOrderQueries::filtered($request->user(), $filters)->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status'),
            'filters' => $filters, 'technicians' => (auth()->user()->role === UserRole::Technician ? User::whereKey(auth()->id()) : TeamAssignments::eligible())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request)
    {
        Gate::authorize('create', ServiceOrder::class);
        $filters = $request->validate(['customer_id' => ['nullable', 'integer', 'exists:customers,id'], 'customer_search' => ['nullable', 'string', 'max:100'], 'equipment_search' => ['nullable', 'string', 'max:100']]);
        $customerId = old('customer_id', $filters['customer_id'] ?? null);
        $selected = is_scalar($customerId) ? Customer::find($customerId) : null;

        return view('admin.service-orders.create', [
            'order' => new ServiceOrder, 'customers' => EquipmentOptions::customers($filters['customer_search'] ?? null), 'selectedCustomer' => $selected,
            'equipments' => $selected ? $this->equipmentQuery($selected->id, $filters['equipment_search'] ?? '')->get(['id', 'name', 'serial_number']) : collect(),
            'technicians' => (auth()->user()->role === UserRole::Technician ? User::whereKey(auth()->id()) : TeamAssignments::eligible())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function equipmentQuery(int $customerId, string $search)
    {
        return Equipment::where('customer_id', $customerId)->where('status', 'active')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($search)])->orWhereRaw("serial_number LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($search)])))
            ->orderBy('name')->limit(50);
    }

    public function equipmentOptions(Request $request)
    {
        Gate::authorize('create', ServiceOrder::class);
        $data = $request->validate(['customer_id' => ['required', 'integer', 'exists:customers,id'], 'search' => ['nullable', 'string', 'max:100']]);

        return response()->json(['options' => $this->equipmentQuery((int) $data['customer_id'], $data['search'] ?? '')->get(['id', 'name', 'serial_number'])]);
    }

    public function store(OrderStoreRequest $request, OrderWorkflow $workflow)
    {
        $order = $workflow->open($request->user(), $request->validated());

        return redirect()->route('admin.service-orders.receipt', $order)->with('status', 'OS aberta. Registre agora o recebimento e as fotografias.');
    }

    public function show(ServiceOrder $serviceOrder)
    {
        Gate::authorize('view', $serviceOrder);
        $showFinancial = auth()->user()->role !== UserRole::Technician;

        return view('admin.service-orders.show', [
            'order' => $serviceOrder->load(['customer', 'equipment', 'assignedTechnician', 'openedBy', 'receipt.receivedBy', 'photos', 'completedBy', 'deliveredBy', 'latestQualityCheck', 'latestQuote' => $showFinancial ? fn ($q) => $q->with(['items', 'decidedBy']) : fn ($q) => $q->select('service_order_quotes.id', 'service_order_quotes.service_order_id', 'service_order_quotes.version', 'service_order_quotes.status')->with('items:id,service_order_quote_id,product_id,description,quantity,unit_of_measure_snapshot')]),
            'histories' => $serviceOrder->statusHistories()->when(! $showFinancial, fn ($q) => $q->whereNotIn('event_type', ['assigned', 'quote_prepared', 'quote_decided']))->with('changedBy:id,name')->latest('id')->paginate(15, ['*'], 'history_page'),
            'assessments' => $serviceOrder->assessments()->with('technician:id,name')->latest('id')->paginate(5, ['*'], 'assessment_page'),
            'quotes' => $showFinancial ? $serviceOrder->quotes()->with(['items', 'preparedBy:id,name', 'decidedBy:id,name'])->orderByDesc('version')->paginate(5, ['*'], 'quote_page') : null,
            'showFinancial' => $showFinancial,
            ...($showFinancial ? TeamQueries::assignmentData($serviceOrder) : []),
            ...($showFinancial ? FinancialQueries::orderData($serviceOrder) : []),
            'workLogs' => $serviceOrder->workLogs()->with('technician:id,name')->latest('id')->paginate(10, ['*'], 'work_page'),
            'checks' => $serviceOrder->qualityChecks()->with('checkedBy:id,name')->latest('id')->paginate(5, ['*'], 'quality_page'),
            ...StockQueries::orderData(auth()->user(), $serviceOrder),
            'technicians' => (auth()->user()->role === UserRole::Technician ? User::whereKey(auth()->id()) : TeamAssignments::eligible())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function receipt(ServiceOrder $serviceOrder)
    {
        Gate::authorize('receive', $serviceOrder);
        abort_unless($serviceOrder->status === ServiceOrderStatus::Open, 409);

        return view('admin.service-orders.receipt', ['order' => $serviceOrder->load(['customer', 'equipment'])]);
    }

    public function action(OrderActionRequest $request, ServiceOrder $serviceOrder, OrderWorkflow $workflow, OrderReceipt $receipt, OrderQuotes $quotes)
    {
        $data = $request->validated();
        $actor = $request->user();
        match ($request->operation()) {
            'receive' => $receipt->receive($serviceOrder, $actor, $data),
            'prepare' => $quotes->prepare($serviceOrder, $actor, $data),
            'decide' => $quotes->decide($serviceOrder, $actor, $data),
            'assess' => $workflow->assess($serviceOrder, $actor, $data),
            'work' => $workflow->work($serviceOrder, $actor, $data),
            'quality' => $workflow->quality($serviceOrder, $actor, $data),
            'assign' => $workflow->assign($serviceOrder, $actor, $data),
            'transition' => $workflow->transition($serviceOrder, $actor, $data),
        };

        return redirect()->route('admin.service-orders.show', $serviceOrder)->with('status', 'Operação registrada com sucesso.');
    }
}
