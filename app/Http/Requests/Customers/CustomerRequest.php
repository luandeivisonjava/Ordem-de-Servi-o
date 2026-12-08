<?php

namespace App\Http\Requests\Customers;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Http\Requests\Auth\AuthRequest;
use App\Models\Customer;
use App\Rules\BrazilianDocument;
use App\Support\CustomerData;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class CustomerRequest extends AuthRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer
            ? $this->user()->can('update', $customer)
            : $this->user()->can('create', Customer::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CustomerData::normalize($this->all()));
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(CustomerType::class)],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'document' => ['bail', 'required', 'string', new BrazilianDocument, Rule::unique('customers', 'document')->ignore($this->route('customer'))],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => CustomerData::phoneRules(),
            'whatsapp' => CustomerData::phoneRules(),
            'zip_code' => ['nullable', 'string', 'regex:/^[0-9]{8}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'address_number' => ['nullable', 'string', 'max:30'],
            'complement' => ['nullable', 'string', 'max:100'],
            'neighborhood' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::in(array_keys(CustomerData::states()))],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(CustomerStatus::class)],
            'user_id' => ['prohibited'],
            'role' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $document = $this->input('document');
            if (! is_string($document)) {
                return;
            }
            $type = $this->input('type');
            if (($type === 'individual' && strlen($document) !== 11) || ($type === 'company' && strlen($document) !== 14)) {
                $validator->errors()->add('document', 'O documento deve corresponder ao tipo de cliente selecionado.');
            }
        }];
    }

    public function messages(): array
    {
        return [...parent::messages(),
            Enum::class => 'Selecione uma opção válida para :attribute.',
            'in' => 'Selecione uma opção válida para :attribute.',
            'prohibited' => 'Não é permitido alterar :attribute por este formulário.',
            'whatsapp.regex' => 'Informe um WhatsApp com DDD válido.',
            'zip_code.regex' => 'Informe um CEP com 8 dígitos.',
        ];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'type' => 'tipo', 'status' => 'status', 'whatsapp' => 'WhatsApp', 'zip_code' => 'CEP', 'address' => 'endereço', 'address_number' => 'número', 'complement' => 'complemento', 'neighborhood' => 'bairro', 'city' => 'cidade', 'state' => 'estado', 'notes' => 'observações', 'user_id' => 'vínculo de acesso', 'role' => 'perfil'];
    }
}
