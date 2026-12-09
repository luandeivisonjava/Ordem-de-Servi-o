<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['product_id', 'movement_type', 'quantity', 'unit_cost', 'total_cost', 'service_order_id', 'stock_reservation_id', 'original_movement_id', 'reference_type', 'reference_id', 'document_number', 'product_code_snapshot', 'product_name_snapshot', 'unit_of_measure_snapshot', 'description', 'performed_by', 'occurred_at', 'operation_key', 'request_hash'])]
class StockMovement extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:2', 'total_cost' => 'decimal:2', 'occurred_at' => 'datetime', 'movement_type' => StockMovementType::class];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(StockReservation::class, 'stock_reservation_id');
    }

    public function originalMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'original_movement_id');
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(self::class, 'original_movement_id');
    }
}
