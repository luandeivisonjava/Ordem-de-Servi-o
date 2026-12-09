<?php

namespace App\Http\Requests\Reports;

use App\Enums\ServiceOrderPriority;
use App\Enums\ServiceOrderStatus;
use App\Enums\ServiceOrderType;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Services\Finance\FinancialService;
use App\Support\ReportAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ReportAccess::allows($this->user(), $this->route('section', 'overview'));
    }

    public function rules(): array
    {
        $section = $this->route('section', 'overview');
        $rules = ['period' => ['nullable', Rule::in(['today', '7days', '30days', 'month', 'previous_month', 'custom'])],
            'from' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'],
            'until' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), ['after_or_equal:from'])],
            'page' => ['nullable', 'integer', 'between:1,100000'], 'per_page' => ['nullable', Rule::in([15, 30, 50])],
            'sort' => ['nullable', Rule::in(['asc', 'desc'])]];
        $allowed = match ($section) {
            'overview' => [],
            'orders', 'customers', 'equipment','equipment-history' => ['date_basis', 'status', 'priority', 'service_type', 'technician_id', 'customer_id'],
            'team' => ['technician_id'],
            'financial' => ['financial_category_id', 'payment_method'],
            'accounts','receivables','payables' => ['financial_category_id', 'account_type', 'account_status', 'customer_id'],
            'stock' => ['product_id', 'stock_status', 'is_active'],
            'movements' => ['product_id', 'movement_type', 'service_order_id'],
            'reservations' => ['product_id', 'service_order_id'],
        };
        $filters = ['date_basis' => [Rule::in(['created_at', 'completed_at', 'delivered_at'])],
            'status' => [Rule::enum(ServiceOrderStatus::class)], 'priority' => [Rule::enum(ServiceOrderPriority::class)], 'service_type' => [Rule::enum(ServiceOrderType::class)],
            'technician_id' => ['integer', Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', 'technician')->orWhereIn('id', DB::table('service_order_assignments')->select('technician_id'))), Rule::when($this->user()->role === UserRole::Technician, [Rule::in([$this->user()->id])])],
            'customer_id' => ['integer', Rule::exists('customers', 'id')->when($this->user()->role === UserRole::Technician, fn ($rule) => $rule->where(fn ($q) => $q->whereIn('id', DB::table('service_orders')->select('customer_id')->where('assigned_technician_id', $this->user()->id))))], 'product_id' => ['integer', 'exists:products,id'],
            'service_order_id' => ['integer', Rule::exists('service_orders', 'id')->when($this->user()->role === UserRole::Technician, fn ($q) => $q->where('assigned_technician_id', $this->user()->id))],
            'financial_category_id' => ['integer', 'exists:financial_categories,id'], 'payment_method' => [Rule::in(array_keys(FinancialService::METHODS))],
            'account_type' => [Rule::in(match ($section) {
                'receivables' => ['receivable'],'payables' => ['payable'],default => ['receivable', 'payable']
            })], 'account_status' => [Rule::in(['pending', 'partially_paid', 'paid', 'overdue'])],
            'movement_type' => [Rule::enum(StockMovementType::class)], 'stock_status' => [Rule::in(['low', 'zero', 'available', 'reserved'])], 'is_active' => ['boolean']];
        foreach ($filters as $name => $validation) {
            $rules[$name] = in_array($name, $allowed, true) ? ['nullable', ...$validation] : ['prohibited'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return ['from' => 'data inicial', 'until' => 'data final', 'technician_id' => 'técnico', 'date_basis' => 'data de referência', 'per_page' => 'registros por página', 'sort' => 'ordenação'];
    }
}
