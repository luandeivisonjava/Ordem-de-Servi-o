<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class ReportLabels
{
    public static function filter(string $key): string
    {
        return ['scope' => 'Abrangência', 'period' => 'Período', 'from' => 'Início', 'until' => 'Fim', 'date_basis' => 'Data de referência', 'status' => 'Status', 'priority' => 'Prioridade', 'service_type' => 'Tipo de serviço', 'customer_id' => 'Cliente (ID)', 'technician_id' => 'Técnico (ID)', 'account_type' => 'Tipo de conta', 'account_status' => 'Situação', 'financial_category_id' => 'Categoria (ID)', 'payment_method' => 'Forma de pagamento', 'product_id' => 'Produto (ID)', 'service_order_id' => 'OS (ID)', 'movement_type' => 'Movimento', 'sort' => 'Ordenação', 'stock_status' => 'Estoque', 'is_active' => 'Ativo', 'per_page' => 'Por página', 'page' => 'Página'][$key] ?? $key;
    }

    public static function value(string $key, mixed $value): string
    {
        return match ($key) {
            'from','until' => Carbon::parse($value)->format('d/m/Y'),
            'scope' => (string) $value,
            'is_active' => $value ? 'Sim' : 'Não',
            'stock_status' => ['low' => 'No mínimo ou abaixo', 'zero' => 'Sem disponível', 'available' => 'Com disponível', 'reserved' => 'Com reservas'][$value] ?? $value,
            'period' => ['today' => 'Hoje', '7days' => 'Últimos 7 dias', '30days' => 'Últimos 30 dias', 'month' => 'Mês atual', 'previous_month' => 'Mês anterior', 'custom' => 'Personalizado'][$value] ?? $value,'date_basis' => ['created_at' => 'Abertura', 'completed_at' => 'Conclusão', 'delivered_at' => 'Entrega'][$value] ?? $value,'sort' => $value === 'asc' ? 'Crescente' : 'Decrescente',default => ReportTable::cell((object) ['value' => $value], 'value', ['', match ($key) {
                'status','priority','service_type' => $key,'account_type' => 'account_type','account_status' => 'account_status','payment_method' => 'method','movement_type' => 'movement',default => 'text'
            }])
        };
    }
}
