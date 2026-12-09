<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\CategoryRequest;
use App\Http\Requests\Catalogs\IndexRequest;
use App\Services\Catalogs\SaveCatalogRecord;
use App\Support\Catalog;
use App\Support\EquipmentFields;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CatalogCategoryController extends Controller
{
    public function index(IndexRequest $request)
    {
        $catalog = $request->catalog();
        $filters = $request->validated();
        $query = $catalog['categoryModel']::withCount('items');
        if (! empty($filters['search'])) {
            $query->whereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($filters['search'])]);
        }
        if (isset($filters['is_active'])) {
            $query->where('is_active', $filters['is_active']);
        }

        return view('admin.catalogs.categories', ['catalog' => $catalog, 'filters' => $filters, 'categories' => $query->orderBy('name')->paginate(15)->withQueryString()]);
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
        $record = $id !== null ? $catalog['categoryModel']::findOrFail($id) : new $catalog['categoryModel'];
        Gate::authorize($id !== null ? 'update' : 'create', $id !== null ? $record : $catalog['categoryModel']);

        return view('admin.catalogs.category-form', compact('catalog', 'record'));
    }

    public function store(CategoryRequest $request, SaveCatalogRecord $save)
    {
        return $this->persist($request, $save);
    }

    public function update(CategoryRequest $request, SaveCatalogRecord $save)
    {
        return $this->persist($request, $save);
    }

    private function persist(CategoryRequest $request, SaveCatalogRecord $save)
    {
        $save->save($request->catalog()['key'], true, $request->user(), $request->validated(), $request->record());

        return redirect()->route('admin.'.$request->catalog()['categoryRoute'].'.index')->with('status', 'Categoria salva com sucesso.');
    }
}
