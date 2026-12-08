<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\EquipmentCategories\CategoryIndexRequest;
use App\Http\Requests\EquipmentCategories\CategoryRequest;
use App\Models\EquipmentCategory;
use App\Support\EquipmentFields;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EquipmentCategoryController extends Controller
{
    public function index(CategoryIndexRequest $request)
    {
        $filters = $request->validated();
        $query = EquipmentCategory::withCount('equipments');
        if (isset($filters['search']) && $filters['search'] !== '') {
            $query->whereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($filters['search'])]);
        }
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }

        return view('admin.equipment-categories.index', ['categories' => $query->orderBy('name')->paginate(15)->withQueryString(), 'filters' => $filters]);
    }

    public function create()
    {
        Gate::authorize('create', EquipmentCategory::class);

        return view('admin.equipment-categories.create', ['category' => new EquipmentCategory]);
    }

    public function edit(EquipmentCategory $category)
    {
        Gate::authorize('update', $category);

        return view('admin.equipment-categories.edit', compact('category'));
    }

    public function store(CategoryRequest $request)
    {
        return $this->persist($request, new EquipmentCategory);
    }

    public function update(CategoryRequest $request, EquipmentCategory $category)
    {
        return $this->persist($request, $category);
    }

    private function persist(CategoryRequest $request, EquipmentCategory $category)
    {
        try {
            $category->fill($request->safe()->except('name_key'))->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma categoria com este nome ou identificador.']);
        }

        return redirect()->route('admin.equipment-categories.index')->with('status', 'Categoria salva com sucesso.');
    }
}
