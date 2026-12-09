<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_order_quote_id', 'item_type', 'description', 'quantity', 'unit_price', 'total', 'service_id', 'product_id', 'catalog_code_snapshot', 'item_name_snapshot', 'item_description_snapshot', 'unit_of_measure_snapshot'])]
class ServiceOrderQuoteItem extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderQuote::class, 'service_order_quote_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
