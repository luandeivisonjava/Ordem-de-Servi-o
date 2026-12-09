<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommunicationPreference extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['operational_email' => 'boolean', 'nonessential_email' => 'boolean'];
    }
}
