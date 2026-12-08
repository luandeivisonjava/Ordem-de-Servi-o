<?php

namespace App\Http\Requests\Equipments;

use App\Enums\EquipmentStatus;
use App\Http\Requests\Auth\AuthRequest;
use App\Models\Equipment;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class EquipmentIndexRequest extends AuthRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Equipment::class);
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:100'], 'customer_search' => ['nullable', 'string', 'max:100'], 'category_search' => ['nullable', 'string', 'max:100'], 'customer_id' => ['nullable', 'integer', 'exists:customers,id'], 'equipment_category_id' => ['nullable', 'integer', 'exists:equipment_categories,id'], 'status' => ['nullable', Rule::enum(EquipmentStatus::class)], 'sort' => ['nullable', Rule::in(['newest', 'oldest'])], 'page' => ['nullable', 'integer', 'min:1']];
    }

    public function messages(): array
    {
        return [...parent::messages(), Enum::class => 'Selecione um status válido.', 'exists' => 'Selecione um registro existente.', 'integer' => 'Informe uma opção válida.', 'in' => 'Selecione uma ordenação válida.', 'page.min' => 'Informe uma página válida.'];
    }
}
