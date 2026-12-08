<?php

namespace App\Http\Requests\EquipmentCategories;

use App\Enums\EquipmentStatus;
use App\Http\Requests\Auth\AuthRequest;
use App\Models\EquipmentCategory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class CategoryIndexRequest extends AuthRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', EquipmentCategory::class);
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::enum(EquipmentStatus::class)], 'page' => ['nullable', 'integer', 'min:1']];
    }

    public function messages(): array
    {
        return [...parent::messages(), Enum::class => 'Selecione um status válido.', 'integer' => 'Informe uma página válida.', 'page.min' => 'Informe uma página válida.'];
    }
}
