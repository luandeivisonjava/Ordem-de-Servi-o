<?php

namespace App\Models;

use App\Enums\EquipmentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'description', 'icon', 'status', 'capacity_unit'])]
class EquipmentCategory extends Model
{
    use HasFactory;

    protected $attributes = ['status' => 'active', 'icon' => 'box'];

    protected function casts(): array
    {
        return ['status' => EquipmentStatus::class];
    }

    protected static function booted(): void
    {
        static::saving(function (self $category) {
            $category->name_key = Str::slug($category->name);
        });
    }

    public function equipments(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }
}
