<?php

namespace App\Models;

use App\Enums\ServiceOrderPriority;
use App\Enums\ServiceOrderStatus;
use App\Enums\ServiceOrderType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['customer_id', 'equipment_id', 'assigned_technician_id', 'reported_problem', 'initial_observations', 'internal_notes', 'service_type', 'priority', 'estimated_completion_at'])]
class ServiceOrder extends Model
{
    public function assignments(): HasMany
    {
        return $this->hasMany(ServiceOrderAssignment::class);
    }

    public function financialAccount(): HasOne
    {
        return $this->hasOne(FinancialAccount::class);
    }

    protected function casts(): array
    {
        return ['status' => ServiceOrderStatus::class, 'priority' => ServiceOrderPriority::class, 'service_type' => ServiceOrderType::class, 'quality_cycle' => 'integer',
            'estimated_completion_at' => 'datetime', 'received_at' => 'datetime', 'started_at' => 'datetime', 'completed_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function assignedTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_technician_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function deliveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(ServiceOrderReceipt::class);
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(ServiceOrderAssessment::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(ServiceOrderQuote::class);
    }

    public function latestQuote(): HasOne
    {
        return $this->hasOne(ServiceOrderQuote::class)->ofMany('version', 'max');
    }

    public function workLogs(): HasMany
    {
        return $this->hasMany(ServiceOrderWorkLog::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ServiceOrderPhoto::class);
    }

    public function qualityChecks(): HasMany
    {
        return $this->hasMany(ServiceOrderQualityCheck::class);
    }

    public function latestQualityCheck(): HasOne
    {
        return $this->hasOne(ServiceOrderQualityCheck::class)->latestOfMany();
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ServiceOrderStatusHistory::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function stockReservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }
}
