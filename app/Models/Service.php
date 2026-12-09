<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['service_category_id', 'code', 'name', 'description', 'estimated_duration_minutes', 'price', 'reference_cost', 'warranty_days', 'is_active'])]
class Service extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'warranty_days' => 'integer', 'price' => 'decimal:2', 'reference_cost' => 'decimal:2', 'estimated_duration_minutes' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function quoteItems(): HasMany
    {
        return $this->hasMany(ServiceOrderQuoteItem::class);
    }
}
