<?php

namespace App\Http\Requests\Catalogs;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryRequest extends CatalogRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name_key' => Str::slug($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'name_key' => ['required', 'string', 'max:160', Rule::unique((new ($this->modelClass()))->getTable(), 'name_key')->ignore($this->record())],
            'description' => ['nullable', 'string', 'max:5000'], 'is_active' => ['required', 'boolean'], 'deactivation_confirmed' => ['sometimes', 'boolean']];
    }
}
