<?php

namespace App\Http\Requests\Customers;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Http\Requests\Auth\AuthRequest;
use App\Models\Customer;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class CustomerIndexRequest extends AuthRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Customer::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(CustomerType::class)],
            'status' => ['nullable', Rule::enum(CustomerStatus::class)],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [...parent::messages(), Enum::class => 'Selecione uma opção válida.', 'in' => 'Selecione uma ordenação válida.', 'integer' => 'Informe uma página válida.', 'page.min' => 'Informe uma página válida.'];
    }

    public function attributes(): array
    {
        return ['search' => 'pesquisa'];
    }
}
