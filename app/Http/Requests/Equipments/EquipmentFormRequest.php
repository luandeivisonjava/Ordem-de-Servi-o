<?php

namespace App\Http\Requests\Equipments;

use App\Http\Requests\Auth\AuthRequest;
use App\Models\Equipment;

class EquipmentFormRequest extends AuthRequest
{
    public function authorize(): bool
    {
        $equipment = $this->route('equipment');

        return $equipment ? $this->user()->can('update', $equipment) : $this->user()->can('create', Equipment::class);
    }

    public function rules(): array
    {
        return ['customer_id' => ['nullable', 'integer', 'exists:customers,id'], 'customer_search' => ['nullable', 'string', 'max:100'], 'category_search' => ['nullable', 'string', 'max:100']];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'exists' => 'Selecione um cliente existente.', 'integer' => 'Selecione um cliente válido.'];
    }
}
