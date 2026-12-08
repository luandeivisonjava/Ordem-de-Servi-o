<?php

namespace App\Http\Requests\Equipments;

use App\Http\Requests\Auth\AuthRequest;
use App\Models\Equipment;

class EquipmentOptionsRequest extends AuthRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Equipment::class);
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:100'], 'include_inactive' => ['sometimes', 'boolean']];
    }
}
