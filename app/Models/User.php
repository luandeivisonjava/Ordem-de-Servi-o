<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'document', 'phone'])]
#[Hidden(['password', 'remember_token', 'document', 'phone'])]
class User extends Authenticatable
{
    protected function email(): Attribute
    {
        return Attribute::make(set: function (string $value): array {
            $email = Str::lower(trim($value));
            $attributes = ['email' => $email];
            if ($this->exists && Str::lower(trim((string) $this->getRawOriginal('email'))) !== $email) {
                // Persist address and verification invalidation in the same UPDATE,
                // including model updates performed without events.
                $attributes['email_verified_at'] = null;
            }

            return $attributes;
        });
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function inbox(): MorphMany
    {
        return $this->morphMany(InternalNotification::class, 'notifiable');
    }

    public function canAccessSystem(): bool
    {
        return $this->is_active && ($this->role === UserRole::Customer || ! $this->employee || $this->employee->status === 'active');
    }

    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class);
    }

    protected $attributes = ['role' => 'customer', 'is_active' => true, 'access_version' => 1];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean', 'access_version' => 'integer',
        ];
    }

    public function assignedServiceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class, 'assigned_technician_id');
    }

    public function openedServiceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class, 'opened_by');
    }
}
