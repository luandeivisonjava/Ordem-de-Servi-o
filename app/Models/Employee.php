<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    protected $fillable = ['employee_code', 'mobile', 'job_title', 'department', 'hire_date', 'notes', 'status'];

    protected function casts(): array
    {
        return ['hire_date' => 'date'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function technicianProfile()
    {
        return $this->hasOne(TechnicianProfile::class);
    }
}
