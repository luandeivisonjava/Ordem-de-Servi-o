<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EquipmentOwnershipEvent;
use App\Enums\EquipmentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Equipments\EquipmentFormRequest;
use App\Http\Requests\Equipments\EquipmentIndexRequest;
use App\Http\Requests\Equipments\EquipmentRequest;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Support\EquipmentFields;
use App\Support\EquipmentOptions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EquipmentController extends Controller
{
    public function index(EquipmentIndexRequest $request)
    {
        $filters = $request->validated();
        $query = Equipment::with(['customer:id,name', 'category:id,name,icon']);
        if (isset($filters['search']) && $filters['search'] !== '') {
            $query->where(function ($q) use ($filters) {
                foreach (['name', 'brand', 'model', 'serial_number'] as $field) {
                    $q->orWhereRaw("$field LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($filters['search'])]);
                }
            });
        }
        foreach (['customer_id', 'equipment_category_id', 'status'] as $field) {
            if ($filters[$field] ?? null) {
                $query->where($field, $filters[$field]);
            }
        }
        $direction = ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc';

        return view('admin.equipments.index', [
            'equipments' => $query->orderBy('created_at', $direction)->orderBy('id', $direction)->paginate(15)->withQueryString(), 'filters' => $filters,
            'selectedCustomer' => Customer::find($filters['customer_id'] ?? null),
            'selectedCategory' => EquipmentCategory::find($filters['equipment_category_id'] ?? null),
            'customerOptions' => EquipmentOptions::customers($filters['customer_search'] ?? null),
            'categoryOptions' => EquipmentOptions::categories($filters['category_search'] ?? null, false),
        ]);
    }

    public function create(EquipmentFormRequest $request)
    {
        return $this->form($request, new Equipment, 'create');
    }

    public function edit(EquipmentFormRequest $request, Equipment $equipment)
    {
        return $this->form($request, $equipment, 'edit');
    }

    private function form(EquipmentFormRequest $request, Equipment $equipment, string $view)
    {
        $customerId = old('customer_id', $equipment->customer_id ?? $request->validated('customer_id'));
        if ($equipment->exists && ! $request->user()->can('transfer', $equipment)) {
            $customerId = $equipment->customer_id;
        }
        $categoryId = old('equipment_category_id', $equipment->equipment_category_id);

        return view('admin.equipments.'.$view, [
            'equipment' => $equipment,
            'customers' => EquipmentOptions::customers($request->validated('customer_search')),
            'categories' => EquipmentOptions::categories($request->validated('category_search')),
            'selectedCustomer' => is_scalar($customerId) ? Customer::find($customerId) : null,
            'selectedCategory' => is_scalar($categoryId) ? EquipmentCategory::find($categoryId) : null,
        ]);
    }

    public function store(EquipmentRequest $request)
    {
        return $this->persist($request, new Equipment);
    }

    public function update(EquipmentRequest $request, Equipment $equipment)
    {
        return $this->persist($request, $equipment);
    }

    private function persist(EquipmentRequest $request, Equipment $equipment)
    {
        try {
            $equipment = DB::transaction(function () use ($request, $equipment) {
                if ($equipment->exists) {
                    $equipment = Equipment::lockForUpdate()->findOrFail($equipment->id);
                }
                $isNew = ! $equipment->exists;
                $previousCustomerId = $equipment->customer_id;
                $data = $request->safe()->except(['transfer_confirmed', 'transfer_notes']);
                if (! $isNew && $request->boolean('transfer_confirmed') && $equipment->customer_id === (int) $data['customer_id']) {
                    throw ValidationException::withMessages(['customer_id' => 'Selecione um proprietário diferente para realizar uma transferência.']);
                }
                if ($equipment->exists && $equipment->customer_id !== (int) $data['customer_id']) {
                    if (! $request->user()->can('transfer', $equipment) || ! $request->boolean('transfer_confirmed')) {
                        throw ValidationException::withMessages(['customer_id' => 'A mudança de proprietário exige administrador e confirmação explícita.']);
                    }
                }
                $category = EquipmentCategory::lockForUpdate()->findOrFail($data['equipment_category_id']);
                if ($category->status !== EquipmentStatus::Active && (! $equipment->exists || $equipment->equipment_category_id !== $category->id)) {
                    throw ValidationException::withMessages(['equipment_category_id' => 'Selecione uma categoria ativa.']);
                }
                Customer::lockForUpdate()->findOrFail($data['customer_id']);
                $equipment->fill($data);
                if ($isNew) {
                    $equipment->save();
                }
                if ($isNew || $previousCustomerId !== $equipment->customer_id) {
                    $equipment->ownershipHistories()->create([
                        'previous_customer_id' => $previousCustomerId,
                        'new_customer_id' => $equipment->customer_id,
                        'transferred_by' => $request->user()->role === UserRole::Admin ? $request->user()->id : null,
                        'event_type' => $isNew ? EquipmentOwnershipEvent::InitialRegistration : EquipmentOwnershipEvent::Transfer,
                        'notes' => $isNew ? null : $request->validated('transfer_notes'),
                    ]);
                }
                if (! $isNew) {
                    $equipment->save();
                }

                return $equipment;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['serial_number' => 'Este número de série já está cadastrado para o cliente selecionado.']);
        }

        return redirect()->route('admin.equipments.show', $equipment)->with('status', 'Equipamento salvo com sucesso.');
    }

    public function show(Equipment $equipment)
    {
        Gate::authorize('view', $equipment);

        return view('admin.equipments.show', [
            'equipment' => $equipment->load(['customer', 'category']),
            'ownershipHistories' => $equipment->ownershipHistories()
                ->with(['previousCustomer:id,name', 'newCustomer:id,name', 'transferredBy:id,name'])
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(15, ['*'], 'ownership_page'),
        ]);
    }
}
