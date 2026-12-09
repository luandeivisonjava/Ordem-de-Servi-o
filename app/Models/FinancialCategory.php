<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class FinancialCategory extends Model
{
    protected $fillable = ['name', 'type', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(fn ($category) => $category->name_key = Str::slug($category->name));
    }

    public function accounts()
    {
        return $this->hasMany(FinancialAccount::class);
    }
}
