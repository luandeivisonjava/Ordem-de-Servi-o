<?php

namespace App\Support;

use App\Enums\ServiceOrderPriority;
use App\Enums\ServiceOrderStatus;
use App\Enums\ServiceOrderType;
use App\Enums\StockMovementType;
use App\Services\Finance\FinancialService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

class ReportTable
{
    public array $cursorKeys = [];

    public array $appendices = [];

    public function __construct(public Builder $query, public array $columns, public array $metrics = [], public array $charts = [], public string $note = '') {}

    public static function cell(object $row, string $key, array $column): string
    {
        $value = $row->{$key} ?? null;
        if ($value === null) {
            if ($key === 'completion_technician') {
                return empty($row->completed_at) ? 'Ainda não concluída' : 'Responsabilidade histórica não comprovada';
            }

            return '—';
        }

        return match ($column[1] ?? 'text') {
            'money' => Money::format(Money::integer($value)),
            'quantity' => StockQuantity::label(StockQuantity::decimal(Money::integer($value))),
            'date' => Carbon::parse($value)->format('d/m/Y H:i'),
            'day' => Carbon::parse($value)->format('d/m/Y'),
            'status' => ServiceOrderStatus::from($value)->label(),
            'priority' => ServiceOrderPriority::from($value)->label(),
            'service_type' => ServiceOrderType::from($value)->label(),
            'movement' => StockMovementType::from($value)->label(),
            'method' => FinancialService::METHODS[$value] ?? $value,
            'account_type' => $value === 'receivable' ? 'A receber' : 'A pagar',
            'account_status' => ['pending' => 'Pendente', 'partially_paid' => 'Parcial', 'paid' => 'Liquidada', 'cancelled' => 'Cancelada', 'overdue' => 'Em atraso'][$value] ?? $value,
            'kind' => $value === 'settlement' ? 'Liquidação' : 'Estorno',
            'financial_event' => ['created' => 'Conta gerada', 'saved' => 'Cadastro ou edição', 'settled' => 'Liquidação', 'reversed' => 'Estorno', 'cancel' => 'Cancelamento', 'discount' => 'Desconto autorizado'][$value] ?? 'Registro financeiro',
            'boolean' => $value ? 'Ativo' : 'Inativo',
            'minutes' => number_format((float) $value, 1, ',', '.').' min',
            default => (string) $value,
        };
    }
}
