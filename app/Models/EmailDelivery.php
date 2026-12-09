<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailDelivery extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['context' => 'array', 'attempts' => 'integer', 'total_attempts' => 'integer', 'retry_count' => 'integer',
            'available_at' => 'datetime', 'dispatched_at' => 'datetime', 'locked_until' => 'datetime', 'transmitting_at' => 'datetime', 'sent_at' => 'datetime', 'retried_at' => 'datetime'];
    }

    public function deliveryAttempts()
    {
        return $this->hasMany(EmailDeliveryAttempt::class);
    }
}
