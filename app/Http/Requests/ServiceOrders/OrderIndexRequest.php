<?php

namespace App\Http\Requests\ServiceOrders;

use App\Enums\ServiceOrderPriority;
use App\Enums\ServiceOrderStatus;
use App\Enums\UserRole;
use App\Models\ServiceOrder;
use Illuminate\Validation\Rule;

class OrderIndexRequest extends OrderInputRequest
{
    public function authorize(): bool
    {
        return $this->routeIs('portal.*') ? $this->user()->role === UserRole::Customer : $this->user()->can('viewAny', ServiceOrder::class);
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::enum(ServiceOrderStatus::class)],
            'priority' => ['nullable', Rule::enum(ServiceOrderPriority::class)], 'technician_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'technician')],
            'from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])], 'page' => ['nullable', 'integer', 'min:1']];
    }
}
