<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_order_id', 'technician_id', 'identified_problem', 'diagnosis', 'probable_cause', 'recommended_services', 'required_parts', 'technical_notes', 'assessed_at', 'customer_visible'])]
class ServiceOrderAssessment extends Model
{
    protected function casts(): array
    {
        return ['assessed_at' => 'datetime', 'customer_visible' => 'boolean'];
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }
}
