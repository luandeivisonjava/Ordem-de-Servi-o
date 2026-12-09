<?php

namespace App\Http\Requests\Stock;

use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Http\Requests\Auth\AuthRequest;
use App\Models\StockBalance;
use App\Support\StockQueries;
use Illuminate\Validation\Rule;

class StockIndexRequest extends AuthRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', StockBalance::class);
    }

    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:100'], 'product_id' => ['nullable', 'integer', 'exists:products,id'], 'category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'is_active' => ['nullable', 'boolean'], 'stock_status' => ['nullable', Rule::in(['zero', 'low', 'reserved', 'available'])],
            'movement_type' => ['nullable', Rule::enum(StockMovementType::class)], 'service_order_id' => ['nullable', 'integer', 'exists:service_orders,id'], 'order_number' => ['nullable', 'string', 'max:40'],
            'performed_by' => ['nullable', 'integer', Rule::exists('users', 'id')->when($this->user()->role === UserRole::Technician,
                fn ($rule) => $rule->where(fn ($q) => $q->whereIn('id', StockQueries::responsibleUsers($this->user())->select('users.id'))))], 'from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'page' => ['nullable', 'integer', 'min:1'], 'sort' => ['nullable', Rule::in(['newest', 'oldest', 'name', 'code'])]];
    }
}
