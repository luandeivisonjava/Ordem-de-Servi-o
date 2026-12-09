<?php

namespace App\Http\Requests\Catalogs;

use App\Enums\UnitOfMeasure;
use Illuminate\Validation\Rule;

class ItemRequest extends CatalogRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['code', 'barcode'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => mb_strtoupper(trim($this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        $table = (new ($this->modelClass()))->getTable();
        $money = ['regex:/^\d{1,9}(?:\.\d{1,2})?$/D'];
        $base = ['code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9._\/-]*$/D', Rule::unique($table, 'code')->ignore($this->record())],
            'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', Rule::exists((new ($this->catalog()['categoryModel']))->getTable(), 'id')],
            'warranty_days' => ['nullable', 'integer', 'min:0', 'max:36500'], 'is_active' => ['required', 'boolean'],
            'deactivation_confirmed' => ['sometimes', 'boolean']];

        return [...$base, ...($this->catalog()['key'] === 'services' ? [
            'price' => ['required', ...$money], 'reference_cost' => ['nullable', ...$money],
            'estimated_duration_minutes' => ['nullable', 'integer', 'min:1', 'max:525600'],
        ] : [
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products', 'barcode')->ignore($this->record())],
            'brand' => ['nullable', 'string', 'max:100'], 'model' => ['nullable', 'string', 'max:100'],
            'unit_of_measure' => ['required', Rule::enum(UnitOfMeasure::class)],
            'reference_cost' => ['required', ...$money], 'sale_price' => ['required', ...$money],
            'technical_specifications' => ['nullable', 'string', 'max:5000'],
        ])];
    }
}
