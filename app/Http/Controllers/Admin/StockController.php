<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StockIndexRequest;
use App\Http\Requests\Stock\StockRequest;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ServiceOrder;
use App\Models\StockBalance;
use App\Models\StockReservation;
use App\Services\Stock\StockService;
use App\Support\EquipmentFields;
use App\Support\StockQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StockController extends Controller
{
    public function index(StockIndexRequest $request)
    {
        $filters = $request->validated();
        $base = StockQueries::products($filters);
        $indicators = ['total' => (clone $base)->count(), 'zero' => StockQueries::products([...$filters, 'stock_status' => 'zero'])->count(), 'low' => StockQueries::products([...$filters, 'stock_status' => 'low'])->count(), 'available' => StockQueries::products([...$filters, 'stock_status' => 'available'])->count(), 'reserved' => StockQueries::products([...$filters, 'stock_status' => 'reserved'])->count()];
        $reservedByUnit = (clone $base)->reorder()->select('products.unit_of_measure')->selectRaw('SUM(COALESCE(stock_balances.quantity_reserved,0)) AS total_reserved')->groupBy('products.unit_of_measure')->get()->mapWithKeys(fn ($row) => [$row->unit_of_measure->value => (string) $row->total_reserved]);
        [$field,$direction] = match ($filters['sort'] ?? 'name') {
            'code' => ['products.code', 'asc'],'newest' => ['products.created_at', 'desc'],'oldest' => ['products.created_at', 'asc'],default => ['products.name', 'asc']
        };

        return view('admin.stock.index', ['products' => $base->with('category')->orderBy($field, $direction)->orderBy('products.id', $direction)->paginate(15)->withQueryString(),
            'filters' => $filters, 'indicators' => $indicators, 'reservedByUnit' => $reservedByUnit, 'categories' => ProductCategory::orderBy('name')->get(['id', 'name'])]);
    }

    public function movements(StockIndexRequest $request)
    {
        $filters = $request->validated();
        $query = StockQueries::movements($request->user(), $filters);

        return view('admin.stock.movements', ['movements' => $query->orderBy('occurred_at', ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc')->orderBy('id', ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc')->paginate(15)->withQueryString(), 'filters' => $filters,
            'products' => Product::orderBy('name')->limit(100)->get(['id', 'name', 'code']), 'users' => StockQueries::responsibleUsers($request->user())->orderBy('name')->get(['id', 'name'])]);
    }

    public function reservations(StockIndexRequest $request)
    {
        $query = StockQueries::scoped(StockReservation::query(), $request->user());
        foreach (['product_id', 'service_order_id'] as $field) {
            if ($request->validated($field)) {
                $query->where($field, $request->validated($field));
            }
        }

        return view('admin.stock.reservations', ['reservations' => $query->with(['product:id,name,code,unit_of_measure', 'serviceOrder:id,order_number', 'reservedBy:id,name'])->latest('id')->paginate(15)->withQueryString()]);
    }

    public function create(Request $request)
    {
        Gate::authorize('manage', StockBalance::class);
        $filters = $request->validate(['action' => ['nullable', Rule::in(['entry', 'exit', 'initial_balance', 'adjustment_in', 'adjustment_out'])], 'search' => ['nullable', 'string', 'max:100'], 'product_id' => ['nullable', 'integer', 'exists:products,id']]);
        $products = Product::where('is_active', true)->when(! empty($filters['search']), fn ($q) => $q->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($filters['search'])])->orWhereRaw("code LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($filters['search'])])))->orderBy('name')->limit(50)->get();
        $id = old('product_id', $filters['product_id'] ?? null);
        if (is_scalar($id) && ($selected = Product::find($id))) {
            $products->push($selected);
            $products = $products->unique('id');
        }

        return view('admin.stock.form', ['products' => $products, 'action' => $filters['action'] ?? 'entry', 'productId' => is_scalar($id) ? $id : null]);
    }

    public function store(StockRequest $request, StockService $service)
    {
        $movement = $service->perform($request->user(), $request->operation(), $request->validated());

        return redirect()->route('admin.stock.products.show', $movement->product_id)->with('status', 'Movimentação registrada. Reenvios da mesma operação não duplicam o saldo.');
    }

    public function product(Request $request, Product $product)
    {
        Gate::authorize('viewAny', StockBalance::class);

        return view('admin.stock.product', StockQueries::productData($request->user(), $product));
    }

    public function minimum(StockRequest $request, Product $product, StockService $service)
    {
        $service->minimum($request->user(), $product, $request->validated('minimum_quantity'));

        return back()->with('status', 'Estoque mínimo atualizado.');
    }

    public function order(Request $request, ServiceOrder $serviceOrder)
    {
        Gate::authorize('view', $serviceOrder);
        Gate::authorize('viewAny', StockBalance::class);

        return view('admin.stock.order', ['order' => $serviceOrder->load('latestQuote.items'), ...StockQueries::orderData($request->user(), $serviceOrder)]);
    }

    public function action(StockRequest $request, ServiceOrder $serviceOrder, StockService $service)
    {
        $service->perform($request->user(), $request->operation(), $request->validated(), $serviceOrder);

        return redirect()->route('admin.stock.orders.show', $serviceOrder)->with('status', 'Operação de materiais registrada com sucesso.');
    }
}
