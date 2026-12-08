<?php

namespace App\Models;

use App\Enums\EquipmentOwnershipEvent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['previous_customer_id', 'new_customer_id', 'transferred_by', 'event_type', 'notes'])]
class EquipmentOwnershipHistory extends Model
{
    protected function casts(): array
    {
        return ['event_type' => EquipmentOwnershipEvent::class];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function previousCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'previous_customer_id');
    }

    public function newCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'new_customer_id');
    }

    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }
}
