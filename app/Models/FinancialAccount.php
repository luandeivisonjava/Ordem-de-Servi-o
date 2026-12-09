<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinancialAccount extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['original_cents' => 'integer', 'discount_cents' => 'integer', 'addition_cents' => 'integer', 'net_cents' => 'integer', 'settled_cents' => 'integer', 'issued_on' => 'date', 'due_on' => 'date'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function serviceOrder()
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function quote()
    {
        return $this->belongsTo(ServiceOrderQuote::class, 'service_order_quote_id');
    }

    public function category()
    {
        return $this->belongsTo(FinancialCategory::class, 'financial_category_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function entries()
    {
        return $this->hasMany(FinancialEntry::class);
    }

    public function histories()
    {
        return $this->hasMany(FinancialHistory::class);
    }

    public function balance(): int
    {
        return $this->net_cents - $this->settled_cents;
    }

    public function overdue(): bool
    {
        return $this->status !== 'cancelled' && $this->balance() > 0 && $this->due_on->lt(today());
    }

    public function label(): string
    {
        return match ($this->status) {
            'paid' => 'Quitado','partially_paid' => 'Parcial','cancelled' => 'Cancelado',default => 'Pendente'
        };
    }
}
