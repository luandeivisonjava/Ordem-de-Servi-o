<?php

namespace App\Http\Requests\Catalogs;

use Illuminate\Validation\Rule;

class IndexRequest extends CatalogRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', $this->modelClass());
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:100'], 'category_id' => ['nullable', 'integer', Rule::exists((new ($this->catalog()['categoryModel']))->getTable(), 'id')],
            'is_active' => ['nullable', 'boolean'], 'sort' => ['nullable', Rule::in(['name', 'code', 'newest', 'oldest'])], 'page' => ['nullable', 'integer', 'min:1']];
    }
}
