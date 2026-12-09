<?php

namespace App\Services\Catalogs;

use App\Models\Product;
use App\Models\User;
use App\Support\Catalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveCatalogRecord
{
    public function save(string $key, bool $categoryMode, User $actor, array $data, ?Model $record = null): Model
    {
        $catalog = Catalog::definition($key);
        $model = $catalog[$categoryMode ? 'categoryModel' : 'model'];
        try {
            return DB::transaction(function () use ($catalog, $model, $categoryMode, $actor, $data, $record) {
                $record = $record ? $model::lockForUpdate()->findOrFail($record->id) : new $model;
                Gate::forUser($actor)->authorize($record->exists ? 'update' : 'create', $record->exists ? $record : $model);
                if ($record->exists && $record->is_active && ! (bool) $data['is_active'] && ! ($data['deactivation_confirmed'] ?? false)) {
                    throw ValidationException::withMessages(['deactivation_confirmed' => 'Confirme explicitamente a inativação.']);
                }
                if (! $categoryMode) {
                    if ($record instanceof Product && $record->exists && $record->unit_of_measure->value !== ($data['unit_of_measure'] ?? $record->unit_of_measure->value) && $record->stockBalance()->exists()) {
                        throw ValidationException::withMessages(['unit_of_measure' => 'Não é permitido alterar a unidade após iniciar o controle de estoque. Preserve o histórico e cadastre outro produto se necessário.']);
                    }
                    $category = $catalog['categoryModel']::lockForUpdate()->findOrFail($data['category_id']);
                    if (! $category->is_active && (! $record->exists || $record->getAttribute($catalog['foreignKey']) !== $category->id)) {
                        throw ValidationException::withMessages(['category_id' => 'Selecione uma categoria ativa. A categoria inativa já vinculada pode ser mantida.']);
                    }
                    $data[$catalog['foreignKey']] = $category->id;
                }
                $record->fill(collect($data)->only($record->getFillable())->all())->save();

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe um registro com este nome normalizado, código ou código de barras.']);
        }
    }
}
