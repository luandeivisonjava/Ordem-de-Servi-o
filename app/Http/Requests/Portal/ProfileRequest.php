<?php

namespace App\Http\Requests\Portal;

use App\Enums\UserRole;
use App\Http\Requests\Auth\AuthRequest;
use App\Support\CustomerData;
use Illuminate\Validation\Rule;

class ProfileRequest extends AuthRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Customer && $this->user()->customer !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CustomerData::normalize($this->all()));
    }

    public function rules(): array
    {
        $rules = ['name' => ['required', 'string', 'min:3', 'max:255'], 'phone' => CustomerData::phoneRules(), 'whatsapp' => CustomerData::phoneRules(),
            'zip_code' => ['nullable', 'regex:/^[0-9]{8}$/'], 'address' => ['nullable', 'string', 'max:255'], 'address_number' => ['nullable', 'string', 'max:30'],
            'complement' => ['nullable', 'string', 'max:100'], 'neighborhood' => ['nullable', 'string', 'max:100'], 'city' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', Rule::in(array_keys(CustomerData::states()))]];
        foreach (['role', 'is_active', 'status', 'user_id', 'customer_id', 'id', 'email', 'password', 'document', 'type', 'notes', 'access_version'] as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [...parent::messages(), 'regex' => 'Informe um valor válido para :attribute.', 'in' => 'Selecione uma opção válida para :attribute.', 'prohibited' => 'Não é permitido alterar :attribute neste formulário.'];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'whatsapp' => 'WhatsApp', 'zip_code' => 'CEP', 'address' => 'endereço', 'address_number' => 'número', 'complement' => 'complemento', 'neighborhood' => 'bairro', 'city' => 'cidade', 'state' => 'estado', 'role' => 'perfil', 'status' => 'situação', 'notes' => 'notas internas', 'user_id' => 'usuário', 'customer_id' => 'cliente'];
    }
}
