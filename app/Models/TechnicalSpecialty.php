<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class TechnicalSpecialty extends Model
{
    protected $fillable = ['name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(fn ($record) => $record->name_key = Str::slug($record->name));
    }

    public function technicians()
    {
        return $this->belongsToMany(TechnicianProfile::class, 'technician_specialty');
    }
}
