<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['service_order_id', 'received_by', 'received_at', 'physical_condition', 'reported_accessories', 'appearance_notes', 'functional_condition', 'customer_observations'])]
class ServiceOrderReceipt extends Model
{
    protected function casts(): array
    {
        return ['received_at' => 'datetime'];
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ServiceOrderPhoto::class, 'service_order_receipt_id');
    }
}
