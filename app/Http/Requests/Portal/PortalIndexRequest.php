<?php

namespace App\Http\Requests\Portal;

use App\Enums\UserRole;
use App\Http\Requests\ServiceOrders\OrderInputRequest;
use Illuminate\Validation\Rule;

class PortalIndexRequest extends OrderInputRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Customer;
    }

    public function rules(): array
    {
        $statuses = match (true) {
            $this->routeIs('portal.quotes.index') => ['pending', 'approved', 'rejected', 'superseded'],
            $this->routeIs('portal.finance.index') => ['pending', 'partially_paid', 'paid', 'overdue', 'cancelled'],
            default => [],
        };

        return ['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'between:1,100000'], 'status' => ['nullable', Rule::in($statuses)]];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'between' => 'Informe uma página entre :min e :max.'];
    }
}
