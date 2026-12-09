<?php

namespace App\Models;

use App\Enums\EquipmentStatus;
use App\Enums\EquipmentVoltage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['customer_id', 'equipment_category_id', 'name', 'brand', 'model', 'serial_number', 'asset_tag', 'voltage', 'capacity', 'capacity_unit', 'power', 'screen_size', 'color', 'description', 'accessories', 'technical_specifications', 'condition_notes', 'purchase_date', 'status'])]
class Equipment extends Model
{
    use HasFactory;

    protected $table = 'equipments';

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['status' => EquipmentStatus::class, 'voltage' => EquipmentVoltage::class, 'capacity' => 'decimal:3', 'power' => 'decimal:2', 'screen_size' => 'decimal:2', 'purchase_date' => 'date', 'technical_specifications' => 'array'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EquipmentCategory::class, 'equipment_category_id');
    }

    public function ownershipHistories(): HasMany
    {
        return $this->hasMany(EquipmentOwnershipHistory::class);
    }

    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class);
    }
}
