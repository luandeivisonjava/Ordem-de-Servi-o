<?php

namespace App\Support\Reports;

use App\Enums\StockMovementType;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Support\ReportTable;
use App\Support\StockQueries;

class StockReports
{
    public function __construct(private User $user, private array $filters, private array $period) {}

    public static function milli(string $sql): string
    {
        return "CAST(ROUND(($sql)*1000,0) AS SIGNED)";
    }

    public function stock(): ReportTable
    {
        $filters = $this->filters;
        // Available zero includes stock fully reserved, unlike the physical-zero operational filter.
        unset($filters['stock_status']);
        $base = StockQueries::products($filters)->toBase();
        $available = 'COALESCE(stock_balances.quantity_on_hand,0)-COALESCE(stock_balances.quantity_reserved,0)';
        match ($this->filters['stock_status'] ?? null) {
            'zero' => $base->whereRaw("$available=0"), 'low' => $base->whereNotNull('stock_balances.minimum_quantity')->whereRaw("$available<=stock_balances.minimum_quantity"),
            'available' => $base->whereRaw("$available>0"), 'reserved' => $base->where('stock_balances.quantity_reserved', '>', 0), default => null,
        };
        $metrics = ['Produtos · posição atual' => (string) (clone $base)->count(), 'Ativos' => (string) (clone $base)->where('products.is_active', true)->count(), 'Inativos' => (string) (clone $base)->where('products.is_active', false)->count(),
            'No mínimo ou abaixo' => (string) (clone $base)->whereNotNull('stock_balances.minimum_quantity')->whereRaw("$available<=stock_balances.minimum_quantity")->count(), 'Sem saldo disponível' => (string) (clone $base)->whereRaw("$available=0")->count()];
        $counts = StockQueries::scoped(StockMovement::query(), $this->user)->whereBetween('occurred_at', $this->period)->whereColumn('product_id', 'products.id')->selectRaw('COUNT(*)')->toBase();
        $query = $base->select('products.code', 'products.name', 'products.unit_of_measure', 'products.is_active')->selectRaw(self::milli('COALESCE(stock_balances.quantity_on_hand,0)').' AS on_hand, '.self::milli('COALESCE(stock_balances.quantity_reserved,0)').' AS reserved, '.self::milli($available).' AS available, '.self::milli('stock_balances.minimum_quantity').' AS minimum')->selectSub($counts, 'movements_count')->orderBy('movements_count', $this->filters['sort'] ?? 'desc')->orderBy('products.id');

        return new ReportTable($query, ['code' => ['Código'], 'name' => ['Produto'], 'is_active' => ['Situação', 'boolean'], 'unit_of_measure' => ['Unidade'], 'on_hand' => ['Físico', 'quantity'], 'reserved' => ['Reservado', 'quantity'], 'available' => ['Disponível', 'quantity'], 'minimum' => ['Mínimo', 'quantity'], 'movements_count' => ['Movimentos no período']], $metrics, [], 'Saldos, mínimos e cadastros são posições atuais; o período filtra somente a contagem de movimentações. Produtos ordenados por volume de registros, sem somar unidades incompatíveis. Mínimo nulo não é zero.');
    }

    public function movements(): ReportTable
    {
        $filters = [...$this->filters, 'from' => $this->period[0]->toDateString(), 'until' => $this->period[1]->toDateString()];
        $base = StockQueries::movements($this->user, $filters)->toBase();
        $counts = (clone $base)->select('movement_type')->selectRaw('COUNT(*) AS total')->groupBy('movement_type')->get();
        $chart = $counts->map(fn ($r) => ['label' => StockMovementType::from($r->movement_type)->label(), 'value' => (int) $r->total])->all();
        $query = $base->leftJoin('service_orders as o', 'o.id', '=', 'stock_movements.service_order_id')->select('stock_movements.occurred_at', 'stock_movements.product_code_snapshot as code', 'stock_movements.product_name_snapshot as name', 'stock_movements.unit_of_measure_snapshot as unit', 'stock_movements.movement_type', 'o.order_number')->selectRaw(self::milli('stock_movements.quantity').' AS quantity_milli')->orderBy('stock_movements.occurred_at', $this->filters['sort'] ?? 'desc')->orderBy('stock_movements.id', $this->filters['sort'] ?? 'desc');
        $query->leftJoin('users as movement_actor', 'movement_actor.id', '=', 'stock_movements.performed_by')->addSelect('stock_movements.description', 'movement_actor.name as responsible');

        return new ReportTable($query, ['occurred_at' => ['Data', 'date'], 'code' => ['Código'], 'name' => ['Produto histórico'], 'unit' => ['Unidade histórica'], 'movement_type' => ['Movimento', 'movement'], 'quantity_milli' => ['Quantidade', 'quantity'], 'order_number' => ['OS'], 'responsible' => ['Responsável'], 'description' => ['Observação']], ['Movimentações no período' => (string) $counts->sum('total')], ['Distribuição de movimentos · registros' => $chart], 'Entradas, saídas, consumo por OS, devoluções e reservas são discriminados pelo tipo. Quantidades individuais têm três casas; não se somam M, UN, KG e outras unidades. Técnicos mantêm o escopo operacional: movimentos manuais e OS atualmente atribuídas.');
    }

    public function reservations(): ReportTable
    {
        $base = StockQueries::scoped(StockReservation::query(), $this->user)->whereIn('stock_reservations.status', ['active', 'partially_consumed'])->whereBetween('stock_reservations.created_at', $this->period)
            ->when($this->filters['product_id'] ?? null, fn ($q, $v) => $q->where('product_id', $v))->when($this->filters['service_order_id'] ?? null, fn ($q, $v) => $q->where('service_order_id', $v))->toBase();
        $metrics = ['Reservas ainda ativas · criadas no período' => (string) (clone $base)->count()];
        $query = $base->join('products as p', 'p.id', '=', 'stock_reservations.product_id')->join('service_orders as o', 'o.id', '=', 'stock_reservations.service_order_id')->select('p.code', 'p.name', 'p.unit_of_measure', 'o.order_number', 'stock_reservations.created_at')->selectRaw(self::milli('quantity-quantity_consumed-quantity_released').' AS remaining')->orderBy('stock_reservations.created_at', $this->filters['sort'] ?? 'desc')->orderBy('stock_reservations.id', $this->filters['sort'] ?? 'desc');

        return new ReportTable($query, ['code' => ['Código'], 'name' => ['Produto'], 'unit_of_measure' => ['Unidade'], 'order_number' => ['OS'], 'remaining' => ['Quantidade restante', 'quantity'], 'created_at' => ['Reservada em', 'date']], $metrics, [], 'Reservas atualmente ativas, filtradas pela data de criação. Restante = reservado − consumido − liberado. Nenhum saldo é alterado por esta consulta.');
    }
}
