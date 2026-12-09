<?php

namespace App\Http\Requests\ServiceOrders;

use App\Enums\ServiceOrderPriority;
use App\Enums\ServiceOrderType;
use App\Models\ServiceOrder;
use Illuminate\Validation\Rule;

class OrderStoreRequest extends OrderInputRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ServiceOrder::class);
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'], 'equipment_id' => ['required', 'integer', 'exists:equipments,id'],
            'assigned_technician_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'technician')],
            'availability_override' => ['sometimes', 'boolean'], 'override_reason' => ['nullable', 'string', 'max:5000'], 'assignment_notes' => ['nullable', 'string', 'max:5000'],
            'service_type' => ['required', Rule::enum(ServiceOrderType::class)], 'priority' => ['required', Rule::enum(ServiceOrderPriority::class)],
            'reported_problem' => ['required', 'string', 'max:5000'], 'initial_observations' => ['nullable', 'string', 'max:5000'],
            'internal_notes' => ['nullable', 'string', 'max:5000'], 'estimated_completion_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after_or_equal:now'],
        ];
    }
}
