<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailDeliveryAttempt extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
