<?php

namespace App\Http\Requests\Catalogs;

use App\Http\Requests\Auth\AuthRequest;
use App\Support\Catalog;
use Illuminate\Database\Eloquent\Model;

abstract class CatalogRequest extends AuthRequest
{
    public function catalog(): array
    {
        return Catalog::definition((string) $this->route('catalog'));
    }

    public function isCategory(): bool
    {
        return (bool) $this->route('categoryMode', false);
    }

    public function modelClass(): string
    {
        return $this->catalog()[$this->isCategory() ? 'categoryModel' : 'model'];
    }

    public function record(): ?Model
    {
        return $this->route('record') !== null ? $this->modelClass()::findOrFail($this->route('record')) : null;
    }

    public function authorize(): bool
    {
        $record = $this->record();

        return $record ? $this->user()->can('update', $record) : $this->user()->can('create', $this->modelClass());
    }

    public function messages(): array
    {
        return [...parent::messages(), 'unique' => 'Este valor já está cadastrado, inclusive entre registros inativos.', 'exists' => 'Selecione uma categoria existente.',
            'regex' => 'Informe um formato válido para :attribute. Valores monetários usam ponto e até duas casas decimais.',
            'integer' => 'Informe um número inteiro para :attribute.', 'boolean' => 'Selecione uma opção válida para :attribute.',
            'min.numeric' => 'O valor de :attribute deve ser no mínimo :min.', 'max.numeric' => 'O valor de :attribute deve ser no máximo :max.',
            'accepted' => 'Confirme explicitamente a inativação.', 'required_if' => 'Confirme explicitamente a inativação.'];
    }

    public function attributes(): array
    {
        return ['name' => 'nome', 'name_key' => 'nome normalizado', 'code' => 'código', 'barcode' => 'código de barras', 'description' => 'descrição', 'category_id' => 'categoria',
            'price' => 'preço', 'sale_price' => 'preço de venda', 'reference_cost' => 'custo de referência', 'is_active' => 'situação', 'unit_of_measure' => 'unidade de medida',
            'estimated_duration_minutes' => 'duração estimada', 'warranty_days' => 'garantia em dias', 'brand' => 'marca', 'model' => 'modelo',
            'technical_specifications' => 'especificações técnicas', 'deactivation_confirmed' => 'confirmação de inativação'];
    }
}
