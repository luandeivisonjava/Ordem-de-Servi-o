<?php

namespace App\Http\Requests;

use App\Http\Requests\ServiceOrders\OrderInputRequest;
use Illuminate\Validation\Rule;

class DashboardRequest extends OrderInputRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['period' => ['nullable', Rule::in(['today', '7days', '30days', 'month', 'previous_month', 'custom'])],
            'from' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'until' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d', Rule::when($this->filled('from'), ['after_or_equal:from'])],
            'page' => ['nullable', 'integer', 'between:1,100000']];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'required_if' => 'Informe :attribute para o período personalizado.', 'between' => 'Informe uma página entre :min e :max.'];
    }
}
