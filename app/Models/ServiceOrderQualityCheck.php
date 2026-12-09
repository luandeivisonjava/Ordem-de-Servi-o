<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_order_id', 'checked_by', 'procedures', 'quality_cycle', 'result', 'notes', 'checked_at'])]
class ServiceOrderQualityCheck extends Model
{
    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'quality_cycle' => 'integer'];
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
