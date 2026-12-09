<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TechnicianProfile extends Model
{
    protected $fillable = ['technical_description', 'service_capacity', 'is_available', 'notes'];

    protected function casts(): array
    {
        return ['is_available' => 'boolean', 'service_capacity' => 'integer'];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function specialties()
    {
        return $this->belongsToMany(TechnicalSpecialty::class, 'technician_specialty');
    }
}
