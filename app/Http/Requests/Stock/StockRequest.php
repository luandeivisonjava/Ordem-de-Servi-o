<?php

namespace App\Http\Requests\Stock;

use App\Http\Requests\Auth\AuthRequest;
use App\Models\StockBalance;
use Illuminate\Validation\Rule;

class StockRequest extends AuthRequest
{
    public function operation(): string
    {
        if ($this->route('operation') !== null) {
            return (string) $this->route('operation');
        }

        return in_array($this->input('action'), ['entry', 'exit', 'initial_balance', 'adjustment_in', 'adjustment_out'], true) ? $this->input('action') : '';
    }

    public function authorize(): bool
    {
        if ($this->operation() === '') {
            return false;
        }
        $ability = match ($this->operation()) {
            'adjustment_in','adjustment_out','initial_balance','minimum' => 'adjust','reserve' => 'reserve','consume' => 'consume','return' => 'return','release' => 'release',default => 'manage'
        };

        return $this->user()->can($ability, $this->route('serviceOrder') ? [StockBalance::class, $this->route('serviceOrder')] : StockBalance::class);
    }

    public function rules(): array
    {
        $quantity = ['required', 'regex:/^\d{1,11}(?:[.,]\d{1,3})?$/D'];
        if ($this->operation() === 'minimum') {
            return ['minimum_quantity' => ['nullable', 'regex:/^\d{1,11}(?:[.,]\d{1,3})?$/D']];
        }
        $base = ['operation_key' => ['required', 'uuid'], 'confirmed' => ['required', 'accepted'], 'description' => ['required', 'string', 'max:5000']];
        if (! $this->route('serviceOrder')) {
            return [...$base, 'action' => ['required', Rule::in(['entry', 'exit', 'initial_balance', 'adjustment_in', 'adjustment_out'])], 'product_id' => ['required', 'integer', 'exists:products,id'], 'quantity' => $quantity,
                'unit_cost' => ['nullable', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/D'], 'document_number' => ['nullable', 'string', 'max:100'],
                'occurred_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'before_or_equal:now']];
        }

        return [...$base, ...match ($this->operation()) {
            'reserve' => ['product_id' => ['required', 'integer', 'exists:products,id'], 'quantity' => $quantity, 'quote_item_id' => ['nullable', 'integer', 'exists:service_order_quote_items,id'], 'unquoted_confirmed' => ['sometimes', 'boolean']],
            'consume' => ['product_id' => ['nullable', 'required_without:reservation_id', 'integer', 'exists:products,id'], 'reservation_id' => ['nullable', 'integer', 'exists:stock_reservations,id'], 'quantity' => $quantity, 'direct_confirmed' => ['sometimes', 'boolean']],
            'release' => ['reservation_id' => ['required', 'integer', 'exists:stock_reservations,id']],
            'return' => ['original_movement_id' => ['required', 'integer', 'exists:stock_movements,id'], 'quantity' => $quantity],default => [],
        }];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'accepted' => 'Confirme explicitamente a operação.', 'uuid' => 'A chave da operação é inválida. Recarregue o formulário.',
            'regex' => 'Informe uma quantidade com até três casas decimais ou um custo com até duas casas, conforme o campo.',
            'exists' => 'Selecione um registro existente.', 'before_or_equal' => 'A data não pode ser futura.', 'date_format' => 'Informe data e hora válidas.'];
    }

    public function attributes(): array
    {
        return ['quantity' => 'quantidade', 'product_id' => 'produto', 'description' => 'descrição ou justificativa', 'operation_key' => 'chave da operação', 'unit_cost' => 'custo unitário', 'occurred_at' => 'data', 'confirmed' => 'confirmação', 'minimum_quantity' => 'estoque mínimo', 'reservation_id' => 'reserva', 'original_movement_id' => 'consumo original', 'quote_item_id' => 'item do orçamento', 'document_number' => 'documento', 'unquoted_confirmed' => 'confirmação da exceção', 'direct_confirmed' => 'confirmação do consumo direto'];
    }
}
