<?php

namespace App\Http\Requests;

use App\Http\Requests\ServiceOrders\OrderInputRequest;
use App\Services\Notifications\InternalNotifications;
use Illuminate\Validation\Rule;

class NotificationIndexRequest extends OrderInputRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['state' => ['nullable', Rule::in(['read', 'unread'])], 'kind' => ['nullable', Rule::in(array_keys(InternalNotifications::KINDS))], 'page' => ['nullable', 'integer', 'between:1,100000']];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'state' => 'estado de leitura', 'kind' => 'tipo de notificação'];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'between' => 'Informe uma página entre :min e :max.'];
    }
}
