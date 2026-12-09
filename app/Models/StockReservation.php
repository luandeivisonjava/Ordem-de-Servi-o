<?php

namespace App\Models;

use App\Support\StockQuantity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_order_id', 'product_id', 'service_order_quote_item_id', 'quantity', 'quantity_consumed', 'quantity_released', 'status', 'reserved_by', 'released_by', 'consumed_at', 'released_at', 'notes'])]
class StockReservation extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'quantity_consumed' => 'decimal:3', 'quantity_released' => 'decimal:3', 'consumed_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    public function quoteItem(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderQuoteItem::class, 'service_order_quote_item_id');
    }

    public function reservedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_by');
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function remaining(): int
    {
        return StockQuantity::milli($this->quantity, null, true) - StockQuantity::milli($this->quantity_consumed, null, true) - StockQuantity::milli($this->quantity_released, null, true);
    }
}
