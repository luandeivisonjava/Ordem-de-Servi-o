<?php

namespace App\Http\Requests\Finance;

use App\Models\FinancialAccount;
use App\Services\Finance\FinancialService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FinancialRequest extends FormRequest
{
    public function authorize(): bool
    {
        $action = $this->route('operation');
        $account = $this->route('account');

        return match ($action) {
            'settle' => $account instanceof FinancialAccount && Gate::allows('settle', $account),
            'reverse','cancel','discount' => Gate::allows('administrative', FinancialAccount::class),
            'sync' => in_array($this->user()?->role->value, ['admin', 'finance', 'attendant'], true),
            'save','category' => Gate::allows('manage', FinancialAccount::class),
            default => $account instanceof FinancialAccount ? Gate::allows('view', $account) : Gate::allows('viewAny', FinancialAccount::class),
        };
    }

    public function rules(): array
    {
        $money = ['regex:/^\d{1,12}(?:[.,]\d{1,2})?$/D'];
        $operation = $this->route('operation');
        $confirmation = ['confirmed' => ['accepted'], 'reason' => ['required', 'string', 'max:5000']];
        if ($operation === 'sync') {
            return ['confirmed' => ['accepted']];
        }
        if ($operation === 'save') {
            return ['type' => ['required', Rule::in(['receivable', 'payable'])], 'customer_id' => ['required_if:type,receivable', 'nullable', 'integer', 'exists:customers,id'],
                'counterparty' => ['required_if:type,payable', 'nullable', 'string', 'max:255'], 'financial_category_id' => ['required', 'integer', 'exists:financial_categories,id'],
                'description' => ['required', 'string', 'max:255'], 'amount' => ['required', ...$money], 'discount' => ['nullable', ...$money], 'addition' => ['nullable', ...$money],
                'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
                'notes' => ['nullable', 'string', 'max:5000'], 'operation_key' => ['required', 'uuid'], ...$confirmation];
        }
        if (in_array($operation, ['settle', 'reverse'], true)) {
            return ['operation_key' => ['required', 'uuid'], 'confirmed' => ['accepted'], 'notes' => ['required', 'string', 'max:5000'],
                'amount' => [$operation === 'settle' ? 'required' : 'nullable', ...$money],
                'payment_method' => [$operation === 'settle' ? 'required' : 'nullable', Rule::in(array_keys(FinancialService::METHODS))],
                'occurred_at' => ['required', 'date_format:Y-m-d\TH:i', 'before_or_equal:now'], 'transaction_reference' => ['nullable', 'string', 'max:150'],
                'receipt' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:10240']];
        }
        if (in_array($operation, ['cancel', 'discount'], true)) {
            return [...$confirmation, 'discount' => [$operation === 'discount' ? 'required' : 'nullable', ...$money]];
        }
        if ($operation === 'category') {
            return ['name' => ['required', 'string', 'max:255'], 'type' => ['required', Rule::in(['receivable', 'payable'])], 'description' => ['nullable', 'string', 'max:5000'], 'is_active' => ['required', 'boolean']];
        }

        return ['type' => ['nullable', Rule::in(['receivable', 'payable'])], 'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'partially_paid', 'paid', 'overdue', 'cancelled'])],
            'financial_category_id' => ['nullable', 'integer', 'exists:financial_categories,id'], 'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'payment_method' => ['nullable', Rule::in(array_keys(FinancialService::METHODS))],
            'period' => ['nullable', Rule::in(['today', '7days', '30days', 'month', 'previous_month', 'custom'])],
            'from' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'], 'until' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), ['after_or_equal:from'])],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'due'])], 'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'entries_page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'history_page' => ['nullable', 'integer', 'min:1', 'max:100000']];
    }
}
