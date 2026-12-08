<?php

namespace App\Http\Requests\EquipmentCategories;

use App\Enums\EquipmentStatus;
use App\Http\Requests\Auth\AuthRequest;
use App\Models\EquipmentCategory;
use App\Support\EquipmentFields;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class CategoryRequest extends AuthRequest
{
    public function authorize(): bool
    {
        $category = $this->route('category');

        return $category ? $this->user()->can('update', $category) : $this->user()->can('create', EquipmentCategory::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('slug')) || ! $this->filled('slug')) {
            $this->merge(['slug' => Str::slug(is_string($this->input('slug')) && $this->filled('slug') ? $this->input('slug') : (is_string($this->input('name')) ? $this->input('name') : ''))]);
        }
        if (is_string($this->input('name'))) {
            $this->merge(['name_key' => Str::slug($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'regex:/[\\pL\\pN]/u'],
            'name_key' => ['required', 'string', 'max:160', Rule::unique('equipment_categories', 'name_key')->ignore($this->route('category'))],
            'slug' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('equipment_categories', 'slug')->ignore($this->route('category'))],
            'description' => ['nullable', 'string', 'max:2000'], 'icon' => ['required', Rule::in(array_keys(EquipmentFields::icons()))],
            'capacity_unit' => ['nullable', Rule::in(array_keys(EquipmentFields::capacityUnits()))],
            'status' => ['required', Rule::enum(EquipmentStatus::class)],
        ];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'name_key.unique' => 'Já existe uma categoria com este nome.', 'name_key.required' => 'Informe um nome válido para a categoria.', 'name.regex' => 'O nome deve conter letras ou números.', 'slug.unique' => 'Este identificador já está em uso.', 'slug.regex' => 'Use letras, números e hífens no identificador.', 'in' => 'Selecione uma opção válida.', Enum::class => 'Selecione um status válido.'];
    }

    public function attributes(): array
    {
        return ['name' => 'nome', 'slug' => 'identificador', 'description' => 'descrição', 'icon' => 'ícone', 'capacity_unit' => 'unidade sugerida', 'status' => 'status'];
    }
}
