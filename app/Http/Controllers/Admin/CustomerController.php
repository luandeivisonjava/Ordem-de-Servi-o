<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\CustomerIndexRequest;
use App\Http\Requests\Customers\CustomerRequest;
use App\Models\Customer;
use App\Support\CustomerData;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    public function index(CustomerIndexRequest $request)
    {
        $filters = $request->validated();
        $query = Customer::query();
        $search = $filters['search'] ?? null;
        if ($search !== null && $search !== '') {
            $normalized = CustomerData::normalize(['document' => $search])['document'];
            $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $normalizedLiteral = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $normalized ?? $search);
            $query->where(function ($query) use ($literal, $normalizedLiteral) {
                foreach (['name', 'email'] as $field) {
                    $query->orWhereRaw("$field LIKE ? ESCAPE '!'", ['%'.$literal.'%']);
                }
                foreach (['document', 'phone'] as $field) {
                    $query->orWhereRaw("$field LIKE ? ESCAPE '!'", ['%'.$normalizedLiteral.'%']);
                }
            });
        }
        foreach (['type', 'status'] as $field) {
            if ($filters[$field] ?? null) {
                $query->where($field, $filters[$field]);
            }
        }
        $direction = ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc';

        return view('admin.customers.index', [
            'customers' => $query->orderBy('created_at', $direction)->orderBy('id', $direction)->paginate(15)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        Gate::authorize('create', Customer::class);

        return view('admin.customers.create', ['customer' => new Customer]);
    }

    public function store(CustomerRequest $request)
    {
        try {
            $customer = Customer::create($request->validated());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['document' => 'Este CPF ou CNPJ já está cadastrado.']);
        }

        return redirect()->route('admin.customers.show', $customer)->with('status', 'Cliente cadastrado com sucesso.');
    }

    public function show(Customer $customer)
    {
        Gate::authorize('view', $customer);

        return view('admin.customers.show', [
            'customer' => $customer->load('user:id,email,role')->loadCount('equipments'),
            'equipments' => $customer->equipments()->with('category:id,name,icon')->latest('id')->paginate(15, ['*'], 'equipment_page')->withQueryString(),
        ]);
    }

    public function edit(Customer $customer)
    {
        Gate::authorize('update', $customer);

        return view('admin.customers.edit', compact('customer'));
    }

    public function update(CustomerRequest $request, Customer $customer)
    {
        try {
            $customer->update($request->validated());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['document' => 'Este CPF ou CNPJ já está cadastrado.']);
        }

        return redirect()->route('admin.customers.show', $customer)->with('status', 'Dados comerciais atualizados com sucesso.');
    }
}
