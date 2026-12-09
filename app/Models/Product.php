<?php

namespace App\Models;

use App\Enums\UnitOfMeasure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['product_category_id', 'code', 'barcode', 'name', 'description', 'brand', 'model', 'unit_of_measure', 'reference_cost', 'sale_price', 'warranty_days', 'technical_specifications', 'is_active'])]
class Product extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'warranty_days' => 'integer', 'reference_cost' => 'decimal:2', 'sale_price' => 'decimal:2', 'unit_of_measure' => UnitOfMeasure::class];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function quoteItems(): HasMany
    {
        return $this->hasMany(ServiceOrderQuoteItem::class);
    }

    public function stockBalance(): HasOne
    {
        return $this->hasOne(StockBalance::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function stockReservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }
}
