<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'quantity_on_hand', 'quantity_reserved', 'minimum_quantity'])]
class StockBalance extends Model
{
    protected function casts(): array
    {
        return ['quantity_on_hand' => 'decimal:3', 'quantity_reserved' => 'decimal:3', 'minimum_quantity' => 'decimal:3'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
