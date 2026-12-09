<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_order_id', 'service_order_receipt_id', 'uploaded_by', 'original_name', 'file_path', 'mime_type', 'file_size', 'photo_type', 'description', 'captured_at', 'customer_visible'])]
class ServiceOrderPhoto extends Model
{
    protected function casts(): array
    {
        return ['captured_at' => 'datetime', 'customer_visible' => 'boolean'];
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderReceipt::class, 'service_order_receipt_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
