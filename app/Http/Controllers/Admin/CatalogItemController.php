<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\IndexRequest;
use App\Http\Requests\Catalogs\ItemRequest;
use App\Services\Catalogs\SaveCatalogRecord;
use App\Support\Catalog;
use App\Support\EquipmentFields;
use App\Support\StockQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CatalogItemController extends Controller
{
    public function index(IndexRequest $request)
    {
        $catalog = $request->catalog();
        $filters = $request->validated();
        $query = $catalog['model']::query();
        if ($request->user()->role === UserRole::Technician) {
            $query->select(Catalog::technicalColumns($catalog['key']));
        }
        if (! empty($filters['search'])) {
            $query->where(function ($q) use ($catalog, $filters) {
                foreach ($catalog['key'] === 'products' ? ['code', 'name', 'barcode', 'brand'] : ['code', 'name'] as $field) {
                    $q->orWhereRaw("$field LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($filters['search'])]);
                }
            });
        }
        if (! empty($filters['category_id'])) {
            $query->where($catalog['foreignKey'], $filters['category_id']);
        }
        if (isset($filters['is_active'])) {
            $query->where('is_active', $filters['is_active']);
        }
        $counts = (clone $query)->select('is_active')->selectRaw('COUNT(*) AS aggregate')->groupBy('is_active')->pluck('aggregate', 'is_active');
        [$field,$direction] = match ($filters['sort'] ?? 'name') {
            'code' => ['code', 'asc'],'newest' => ['created_at', 'desc'],'oldest' => ['created_at', 'asc'],default => ['name', 'asc']
        };

        return view('admin.catalogs.index', ['catalog' => $catalog, 'filters' => $filters, 'counts' => $counts,
            'records' => $query->with('category')->orderBy($field, $direction)->orderBy('id', $direction)->paginate(15)->withQueryString(),
            'categories' => $catalog['categoryModel']::orderBy('name')->get(['id', 'name', 'is_active'])]);
    }

    public function create(Request $request)
    {
        return $this->form($request);
    }

    public function edit(Request $request)
    {
        return $this->form($request, (int) $request->route('record'));
    }

    private function form(Request $request, ?int $id = null)
    {
        $catalog = Catalog::definition($request->route('catalog'));
        $record = $id !== null ? $catalog['model']::findOrFail($id) : new $catalog['model'];
        Gate::authorize($id !== null ? 'update' : 'create', $id !== null ? $record : $catalog['model']);

        return view('admin.catalogs.form', ['catalog' => $catalog, 'record' => $record,
            'categories' => $catalog['categoryModel']::where('is_active', true)->when($id, fn ($q) => $q->orWhere('id', $record->getAttribute($catalog['foreignKey'])))->orderBy('name')->get()]);
    }

    public function show(Request $request)
    {
        $catalog = Catalog::definition($request->route('catalog'));
        $query = $catalog['model']::with('category');
        if ($request->user()->role === UserRole::Technician) {
            $query->select(Catalog::technicalColumns($catalog['key']));
        }
        $record = $query->findOrFail($request->route('record'));
        Gate::authorize('view', $record);

        return view('admin.catalogs.show', [...compact('catalog', 'record'), ...($catalog['key'] === 'products' ? StockQueries::productData($request->user(), $record) : [])]);
    }

    public function store(ItemRequest $request, SaveCatalogRecord $save)
    {
        return $this->persist($request, $save);
    }

    public function update(ItemRequest $request, SaveCatalogRecord $save)
    {
        return $this->persist($request, $save);
    }

    private function persist(ItemRequest $request, SaveCatalogRecord $save)
    {
        $record = $save->save($request->catalog()['key'], false, $request->user(), $request->validated(), $request->record());

        return redirect()->route('admin.'.$request->catalog()['key'].'.show', $record->id)->with('status', 'Registro salvo com sucesso.');
    }
}
