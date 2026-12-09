<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Equipment;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ServiceOrder;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Finance\FinancialService;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Team\TeamAssignments;
use App\Support\FinancialQueries;
use App\Support\ReportAccess;
use App\Support\ReportCsv;
use App\Support\ReportQueries;
use App\Support\ReportTable;
use Database\Seeders\FinancialCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportsManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Os relatórios só podem migrar SQLite em memória nos testes.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(14, 0));
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
    }

    private function table(string $section, array $filters = [], ?User $user = null): ReportTable
    {
        return ReportQueries::table($user ?? $this->admin, $section, $filters);
    }

    private function order(array $fields = [], ?Equipment $equipment = null, ?User $technician = null): ServiceOrder
    {
        $equipment ??= Equipment::factory()->create();
        $order = app(OrderWorkflow::class)->open($this->admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Falha relatada', 'priority' => 'normal', 'service_type' => 'repair', 'assigned_technician_id' => $technician?->id]);
        if ($fields) {
            foreach ($fields as $key => $value) {
                if (str_ends_with($key, '_at') && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
                    $fields[$key] = $value.' 00:00:00';
                }
            }
            DB::table('service_orders')->where('id', $order->id)->update($fields);
        }

        return $order->refresh();
    }

    private function product(string $unit = 'M', bool $active = true): Product
    {
        $category = ProductCategory::create(['name' => 'Peças '.Str::random(8), 'is_active' => true]);

        return Product::create(['product_category_id' => $category->id, 'code' => Str::upper(Str::random(10)), 'name' => 'Produto de revisão', 'unit_of_measure' => $unit, 'reference_cost' => '1.00', 'sale_price' => '10.00', 'is_active' => $active]);
    }

    private function movement(Product $product, string $type, string $quantity, ?ServiceOrder $order = null): StockMovement
    {
        return StockMovement::create(['product_id' => $product->id, 'movement_type' => $type, 'quantity' => $quantity, 'service_order_id' => $order?->id, 'product_code_snapshot' => $product->code, 'product_name_snapshot' => $product->name, 'unit_of_measure_snapshot' => $product->unit_of_measure->value, 'description' => 'Movimento de revisão', 'performed_by' => $this->admin->id, 'occurred_at' => now(), 'operation_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64)]);
    }

    private function account(string $type = 'receivable', array $extra = []): FinancialAccount
    {
        if (! FinancialCategory::exists()) {
            $this->seed(FinancialCategorySeeder::class);
        }

        return app(FinancialService::class)->save($this->admin, ['type' => $type, 'customer_id' => $type === 'receivable' ? Customer::factory()->create()->id : null, 'counterparty' => 'Fornecedor', 'financial_category_id' => FinancialCategory::where('type', $type)->value('id'), 'description' => 'Conta de revisão', 'amount' => '100.03', 'discount' => '0', 'addition' => '0', 'issued_on' => '2026-11-01', 'due_on' => '2026-12-05', 'reason' => 'Teste isolado', 'confirmed' => true, 'operation_key' => (string) Str::uuid(), ...$extra]);
    }

    private function payment(array $extra = []): array
    {
        return ['amount' => '10.01', 'payment_method' => 'pix', 'occurred_at' => '2026-12-08T10:00', 'notes' => 'Pagamento real de teste', 'confirmed' => true, 'operation_key' => (string) Str::uuid(), ...$extra];
    }

    public function test_general_indicators_use_independent_event_dates_and_current_positions(): void
    {
        $this->order(['created_at' => '2026-11-01', 'completed_at' => '2026-12-02 10:00:00', 'delivered_at' => '2026-12-07 10:00:00', 'status' => 'delivered']);
        $this->order(['created_at' => '2026-12-01', 'status' => 'under_evaluation']);
        $cancelled = $this->order(['created_at' => '2026-11-01']);
        app(OrderWorkflow::class)->transition($cancelled, $this->admin, ['status' => 'cancelled', 'notes' => 'Cancelamento comprovado']);
        $tech = User::factory()->create(['role' => 'technician']);
        $inactive = User::factory()->create(['role' => 'technician']);
        $inactive->employee->update(['status' => 'inactive']);
        $metrics = $this->table('overview')->metrics;
        $this->assertSame('1', $metrics['OS abertas no período']);
        $this->assertSame('1', $metrics['Conclusões no período']);
        $this->assertSame('1', $metrics['Entregas no período']);
        $this->assertSame('1', $metrics['Cancelamentos no período']);
        $this->assertSame('1', $metrics['Técnicos ativos · posição atual']);
        $this->assertSame('3', $metrics['Clientes cadastrados no período']);
        $this->assertSame('3', $metrics['Equipamentos cadastrados no período']);
        $this->assertTrue($tech->is_active);
    }

    public static function periods(): array
    {
        return [['today', '2026-12-08', '2026-12-08'], ['7days', '2026-12-02', '2026-12-08'], ['30days', '2026-11-09', '2026-12-08'], ['month', '2026-12-01', '2026-12-31'], ['previous_month', '2026-11-01', '2026-11-30']];
    }

    #[DataProvider('periods')]
    public function test_predefined_periods_have_inclusive_boundaries(string $period, string $from, string $until): void
    {
        [$start, $end] = FinancialQueries::period(['period' => $period]);
        $this->assertSame($from.' 00:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame($until.' 23:59:59', $end->format('Y-m-d H:i:s'));
        $this->order(['created_at' => $from.' 00:00:00']);
        $this->order(['created_at' => $until.' 23:59:59']);
        $this->order(['created_at' => $start->copy()->subSecond()]);
        $this->assertSame(2, $this->table('orders', ['period' => $period])->query->count());
    }

    public function test_custom_period_and_opening_completion_delivery_are_distinct(): void
    {
        $order = $this->order(['created_at' => '2026-11-01 10:00:00', 'received_at' => '2026-11-01 11:00:00', 'completed_at' => '2026-12-02 10:00:00', 'delivered_at' => '2026-12-04 10:00:00', 'status' => 'delivered']);
        $filter = ['period' => 'custom', 'from' => '2026-12-02', 'until' => '2026-12-02'];
        $this->assertSame(0, $this->table('orders', $filter)->query->count());
        $completed = $this->table('orders', [...$filter, 'date_basis' => 'completed_at']);
        $this->assertSame($order->order_number, $completed->query->sole()->order_number);
        $this->assertSame('100,0%', $completed->metrics['Taxa de conclusão']);
        $this->assertSame(0, $this->table('orders', [...$filter, 'date_basis' => 'delivered_at'])->query->count());
        $this->get('/admin/reports/orders?'.http_build_query([...$filter, 'date_basis' => 'completed_at']))->assertOk()->assertSee($order->order_number);
    }

    public function test_order_filters_and_approved_value_do_not_duplicate_orders(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $order = $this->order(['priority' => 'urgent', 'service_type' => 'maintenance'], technician: $tech);
        $this->order();
        foreach ([1 => '10.01', 2 => '20.02'] as $version => $total) {
            $order->quotes()->create(['version' => $version, 'subtotal' => $total, 'discount' => '0.00', 'total' => $total, 'status' => 'approved', 'prepared_by' => $this->admin->id]);
        }
        $table = $this->table('orders', ['status' => 'open', 'priority' => 'urgent', 'service_type' => 'maintenance', 'customer_id' => $order->customer_id, 'technician_id' => $tech->id]);
        $this->assertSame(1, $table->query->count());
        $this->assertSame(2002, (int) $table->query->sole()->approved_cents);
        $this->assertSame('R$ 20,02', ReportTable::cell($table->query->sole(), 'approved_cents', ['Valor', 'money']));
    }

    public function test_services_performed_require_completed_orders_and_latest_approved_service_lines(): void
    {
        $completed = $this->order(['status' => 'completed', 'completed_at' => now()]);
        $open = $this->order();
        foreach ([$completed, $open] as $order) {
            foreach ([1, 2] as $version) {
                $quote = $order->quotes()->create(['version' => $version, 'subtotal' => '20.00', 'discount' => '0.00', 'total' => '20.00', 'status' => 'approved', 'prepared_by' => $this->admin->id]);
                $quote->items()->create(['item_type' => 'service', 'description' => 'Serviço', 'quantity' => 2, 'unit_price' => '10.00', 'total' => '20.00']);
            }
        }
        $this->assertSame('2', $this->table('overview')->metrics['Serviços de orçamento concluídos no período']);
    }

    public function test_time_averages_distributions_and_monthly_events_use_actual_dates(): void
    {
        $this->order(['created_at' => '2026-12-01 10:00:00', 'received_at' => '2026-12-01 11:00:00', 'completed_at' => '2026-12-01 13:00:00', 'status' => 'completed']);
        $this->order(['created_at' => '2026-12-01 10:00:00', 'received_at' => '2026-12-01 13:00:00', 'status' => 'open']);
        $table = $this->table('orders');
        $this->assertSame('120,0 min', $table->metrics['Tempo até recebimento']);
        $this->assertSame('180,0 min', $table->metrics['Tempo até conclusão']);
        $this->assertSame('50,0%', $table->metrics['Taxa de conclusão']);
        $this->assertSame(2, $table->charts['Aberturas mensais'][0]['value']);
        $this->assertSame(1, $table->charts['Conclusões mensais'][0]['value']);
        $this->assertCount(2, $table->charts['Distribuição por status']);
    }

    public function test_cash_uses_exact_cents_actual_entries_and_reversal_dates_not_quotes(): void
    {
        $a = $this->account();
        $payable = $this->account('payable');
        $service = app(FinancialService::class);
        $entry = $service->record($this->admin, $a, $this->payment());
        $service->record($this->admin, $payable, $this->payment(['amount' => '3.02']));
        $this->order(['status' => 'delivered', 'completed_at' => now(), 'delivered_at' => now()]);
        $table = $this->table('financial');
        $this->assertSame('R$ 10,01', $table->metrics['Recebimentos líquidos de estornos']);
        $this->assertSame('R$ 3,02', $table->metrics['Pagamentos líquidos de estornos']);
        $this->assertSame('R$ 6,99', $table->metrics['Fluxo líquido']);
        $service->record($this->admin, $a, $this->payment(['occurred_at' => '2026-12-08T11:00']), $entry);
        $this->assertSame('R$ 0,00', $this->table('financial')->metrics['Recebimentos líquidos de estornos']);
        $this->assertSame('R$ 10,01', $this->table('financial', ['period' => 'custom', 'from' => '2026-12-08', 'until' => '2026-12-08'])->metrics['Entradas efetivas']);
        $this->assertSame(3, $this->table('financial')->query->count());
        $this->assertSame('R$ 10,01', $table->charts['Recebimentos por forma'][0]['display']);
        $this->assertSame('R$ 3,02', $table->charts['Despesas por categoria · até 20 maiores'][0]['display']);
    }

    public function test_reversal_in_a_later_period_does_not_remove_earlier_cash(): void
    {
        $a = $this->account();
        $s = app(FinancialService::class);
        $entry = $s->record($this->admin, $a, $this->payment(['occurred_at' => '2026-11-20T10:00']));
        $s->record($this->admin, $a, $this->payment(), $entry);
        $this->assertSame('R$ 10,01', $this->table('financial', ['period' => 'previous_month'])->metrics['Recebimentos líquidos de estornos']);
        $this->assertSame('-R$ 10,01', $this->table('financial')->metrics['Recebimentos líquidos de estornos']);
    }

    public function test_cancelled_accounts_are_excluded_from_obligations_without_erasing_real_cash(): void
    {
        $cancelled = $this->account();
        $s = app(FinancialService::class);
        $entry = $s->record($this->admin, $cancelled, $this->payment());
        $s->record($this->admin, $cancelled, $this->payment(), $entry);
        $s->change($this->admin, $cancelled, 'cancel', ['reason' => 'Cancelamento autorizado', 'confirmed' => true]);
        $a = $this->account();
        $s->record($this->admin, $a, $this->payment());
        $table = $this->table('accounts');
        $this->assertSame(1, $table->query->count());
        $this->assertSame('R$ 90,02', $table->metrics['Contas a receber · saldo atual']);
        $this->assertSame('R$ 90,02', $table->metrics['Contas a receber · em atraso hoje']);
        $this->assertSame('R$ 10,01', $this->table('financial')->metrics['Recebimentos líquidos de estornos']);
    }

    public function test_financial_filters_apply_to_metrics_rows_and_exports(): void
    {
        $a = $this->account();
        $s = app(FinancialService::class);
        $s->record($this->admin, $a, $this->payment());
        $s->record($this->admin, $a, $this->payment(['amount' => '2.02', 'payment_method' => 'cash']));
        $table = $this->table('financial', ['payment_method' => 'cash', 'financial_category_id' => $a->financial_category_id]);
        $this->assertSame('R$ 2,02', $table->metrics['Recebimentos líquidos de estornos']);
        $this->assertSame(1, $table->query->count());
        $response = $this->get('/admin/reports/financial/export?payment_method=cash')->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Dinheiro', $csv);
        $this->assertStringNotContainsString('PIX', $csv);
        $this->assertSame(1, $this->table('accounts', ['account_type' => 'receivable', 'account_status' => 'overdue', 'customer_id' => $a->customer_id])->query->count());
    }

    public function test_stock_positions_preserve_fractional_precision_available_zero_and_null_minimum(): void
    {
        $p = $this->product();
        DB::table('stock_balances')->insert(['product_id' => $p->id, 'quantity_on_hand' => '1.125', 'quantity_reserved' => '0.025', 'minimum_quantity' => '1.101']);
        $zero = $this->product('UN', false);
        DB::table('stock_balances')->insert(['product_id' => $zero->id, 'quantity_on_hand' => '2.000', 'quantity_reserved' => '2.000']);
        $table = $this->table('stock');
        $this->assertSame('2', $table->metrics['Produtos · posição atual']);
        $this->assertSame('1', $table->metrics['No mínimo ou abaixo']);
        $this->assertSame('1', $table->metrics['Sem saldo disponível']);
        $this->assertSame('1', $table->metrics['Inativos']);
        $row = $this->table('stock', ['product_id' => $p->id])->query->sole();
        $this->assertSame('1,100', ReportTable::cell($row, 'available', ['Quantidade', 'quantity']));
        $this->assertSame('1,101', ReportTable::cell($row, 'minimum', ['Quantidade', 'quantity']));
        $this->assertSame($zero->code, $this->table('stock', ['stock_status' => 'zero'])->query->sole()->code);
        $this->assertSame(1, $this->table('stock', ['stock_status' => 'low'])->query->count());
    }

    public function test_stock_movements_consumption_returns_reservations_and_units_remain_separate(): void
    {
        $p = $this->product();
        $order = $this->order();
        foreach (['entry', 'exit', 'service_order_consumption', 'service_order_return'] as $type) {
            $this->movement($p, $type, '0.125', $order);
        }
        StockReservation::create(['service_order_id' => $order->id, 'product_id' => $p->id, 'quantity' => '1.125', 'quantity_consumed' => '0.125', 'quantity_released' => '0.025', 'status' => 'partially_consumed', 'reserved_by' => $this->admin->id]);
        $this->assertSame(4, $this->table('movements')->query->count());
        $movement = $this->table('movements', ['movement_type' => 'service_order_consumption'])->query->sole();
        $this->assertSame(125, (int) $movement->quantity_milli);
        $this->assertSame($order->order_number, $movement->order_number);
        $this->assertSame('M', $movement->unit);
        $reservation = $this->table('reservations')->query->sole();
        $this->assertSame(975, (int) $reservation->remaining);
        $this->assertSame(4, (int) $this->table('stock')->query->sole()->movements_count);
    }

    public function test_team_current_load_excludes_closed_orders_and_requires_a_real_overdue_date(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        foreach (['open', 'in_progress', 'completed', 'ready_for_delivery', 'delivered', 'cancelled'] as $status) {
            $this->order(['status' => $status, 'estimated_completion_at' => $status === 'in_progress' ? now()->subDay() : null], technician: $tech);
        }
        $row = $this->table('team')->query->sole();
        $this->assertSame(2, (int) $row->active_orders);
        $this->assertSame(1, (int) $row->execution_orders);
        $this->assertSame(1, (int) $row->overdue_orders);
        $this->assertSame(6, (int) $row->assigned_period);
    }

    public function test_team_history_credits_the_technician_at_each_event_and_preserves_former_profiles(): void
    {
        $first = User::factory()->create(['role' => 'technician']);
        $second = User::factory()->create(['role' => 'technician']);
        $order = $this->order(technician: $first);
        $this->travel(1)->hours();
        $order->forceFill(['completed_at' => now()])->save();
        $order->workLogs()->create(['technician_id' => $first->id, 'description' => 'Execução', 'work_started_at' => now()->subHour(), 'work_finished_at' => now()]);
        $this->travel(1)->hours();
        app(TeamAssignments::class)->assign($order->fresh(), $this->admin, ['assigned_technician_id' => $second->id, 'assignment_version' => $order->assignment_version, 'notes' => 'Transferência técnica']);
        $this->travel(1)->hours();
        $order->forceFill(['delivered_at' => now(), 'status' => 'delivered'])->save();
        $first->forceFill(['role' => 'viewer'])->save();
        $rows = $this->table('team')->query->get()->keyBy('name');
        $this->assertSame(1, (int) $rows[$first->name]->completed_orders);
        $this->assertSame(0, (int) $rows[$first->name]->delivered_orders);
        $this->assertSame(60.0, round((float) $rows[$first->name]->average_minutes, 1));
        $this->assertSame(0, (int) $rows[$second->name]->completed_orders);
        $this->assertSame(1, (int) $rows[$second->name]->delivered_orders);
    }

    public function test_customer_recurrence_and_equipment_transfer_keep_historical_customer(): void
    {
        $equipment = Equipment::factory()->create(['brand' => 'Marca histórica']);
        $original = $equipment->customer;
        $new = Customer::factory()->create();
        $this->order(equipment: $equipment);
        $this->order(equipment: $equipment);
        $equipment->update(['customer_id' => $new->id]);
        $this->order(equipment: $equipment->fresh());
        $rows = $this->table('customers')->query->get()->keyBy('name');
        $this->assertSame(2, (int) $rows[$original->name]->total);
        $this->assertSame(1, (int) $rows[$new->name]->total);
        $this->assertSame('1', $this->table('customers')->metrics['Recorrentes · duas ou mais OS no período']);
        $row = $this->table('equipment')->query->sole();
        $this->assertSame(3, (int) $row->total);
        $this->assertSame(2, (int) $row->historical_customers);
        $this->assertSame(2, $this->table('orders', ['customer_id' => $original->id])->query->count());
    }

    public static function roleSections(): array
    {
        $rows = [];
        foreach (['admin', 'attendant', 'technician', 'finance', 'viewer', 'customer'] as $role) {
            foreach (array_keys(ReportAccess::SECTIONS) as $section) {
                $allowed = $role !== 'customer' && match ($section) {
                    'financial', 'accounts','receivables','payables' => in_array($role, ['admin', 'finance', 'viewer'], true),
                    'team' => in_array($role, ['admin', 'attendant', 'viewer'], true),
                    'customers', 'equipment','equipment-history' => $role !== 'technician',
                    default => true,
                };
                $rows[$role.'-'.$section] = [$role, $section, $allowed];
            }
        }

        return $rows;
    }

    #[DataProvider('roleSections')]
    public function test_all_profiles_are_enforced_on_screen_and_direct_csv_urls(string $role, string $section, bool $allowed): void
    {
        config(['app.debug' => true]);
        $this->actingAs(User::factory()->create(['role' => $role]));
        $screen = $this->getJson('/admin/reports/'.$section);
        $csv = $this->getJson('/admin/reports/'.$section.'/export');
        $screen->assertStatus($allowed ? 200 : 403);
        $csv->assertStatus($allowed ? 200 : 403);
        if (! $allowed) {
            $this->assertSame(['message' => 'Acesso não autorizado.'], $screen->json());
            $this->assertSame(['message' => 'Acesso não autorizado.'], $csv->json());
        } else {
            $this->assertStringStartsWith("\xEF\xBB\xBF", $csv->streamedContent());
        }
    }

    public function test_technician_never_selects_money_colleagues_or_unassigned_orders(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $other = User::factory()->create(['role' => 'technician', 'name' => 'Colega confidencial']);
        $mine = $this->order(technician: $tech);
        $foreign = $this->order(technician: $other);
        $this->actingAs($tech);
        $table = $this->table('orders', user: $tech);
        $this->assertArrayNotHasKey('approved_cents', $table->columns);
        $this->assertStringNotContainsString('service_order_quotes', $table->query->toSql());
        $this->assertSame($mine->order_number, $table->query->sole()->order_number);
        foreach (['/admin/reports/orders', '/admin/reports/orders/export'] as $url) {
            $response = $this->get($url)->assertOk();
            $body = str_ends_with($url, 'export') ? $response->streamedContent() : $response->getContent();
            $this->assertStringNotContainsString($foreign->order_number, $body);
            $this->assertStringNotContainsString($other->name, $body);
            $this->assertStringNotContainsString('R$ ', $body);
            $this->assertStringNotContainsString('approved_cents', $body);
        }
        $this->getJson('/admin/reports/orders?technician_id='.$other->id)->assertUnprocessable();
        $this->getJson('/admin/reports/movements?service_order_id='.$foreign->id)->assertUnprocessable();
    }

    public function test_technician_stock_reuses_the_operational_scope(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $other = User::factory()->create(['role' => 'technician']);
        $p = $this->product();
        $mine = $this->order(technician: $tech);
        $foreign = $this->order(technician: $other);
        $this->movement($p, 'entry', '2.000');
        $this->movement($p, 'service_order_consumption', '0.100', $mine);
        $this->movement($p, 'service_order_consumption', '0.200', $foreign);
        $this->assertSame(2, $this->table('movements', user: $tech)->query->count());
        $this->assertSame(2, (int) $this->table('stock', user: $tech)->query->sole()->movements_count);
    }

    public function test_pagination_ordering_and_csv_share_filters_but_export_all_matching_rows(): void
    {
        for ($i = 0; $i < 18; $i++) {
            $this->order(['priority' => 'high']);
        }
        $excluded = $this->order(['priority' => 'low']);
        $response = $this->get('/admin/reports/orders?priority=high&per_page=15&page=2&sort=asc')->assertOk();
        $this->assertCount(3, $response->viewData('rows')->items());
        $this->assertSame(18, $response->viewData('rows')->total());
        $csv = $this->get('/admin/reports/orders/export?priority=high&per_page=15&page=2&sort=asc')->assertOk()->streamedContent();
        $this->assertSame(18, substr_count($csv, 'OS-2026-'));
        $this->assertStringNotContainsString($excluded->order_number, $csv);
        $first = $this->table('orders', ['sort' => 'asc'])->query->first();
        $last = $this->table('orders', ['sort' => 'desc'])->query->first();
        $this->assertNotSame($first->order_number, $last->order_number);
    }

    public static function formulaStrings(): array
    {
        return [['=HYPERLINK("https://example.test")'], ['+1+1'], ['-1+1'], ['@SUM(A1)'], [" \t=1+1"], ["\ttexto"], ["\r\n=1+1"], ["\u{FEFF}=1+1"]];
    }

    #[DataProvider('formulaStrings')]
    public function test_formula_injection_is_neutralized(string $value): void
    {
        $this->assertSame("'".$value, ReportCsv::safe($value));
        $equipment = Equipment::factory()->create();
        $equipment->customer->update(['name' => $value]);
        $this->order(equipment: $equipment);
        $response = $this->get('/admin/reports/orders/export')->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'".str_replace('"', '""', $value), $csv);
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression('/relatorio-orders-\d{8}-\d{6}\.csv/', $response->headers->get('Content-Disposition'));
    }

    public static function invalidFilters(): array
    {
        return [[['period' => 'anything']], [['period' => 'custom']], [['period' => 'custom', 'from' => '2026-12-09', 'until' => '2026-12-08']], [['period' => 'custom', 'from' => '2026-02-30', 'until' => '2026-12-08']], [['period' => 'custom', 'from' => '2000-01-01', 'until' => '2026-12-08']], [['status' => 'invented']], [['priority' => 'sql']], [['technician_id' => 999999]], [['customer_id' => 999999]], [['date_basis' => 'internal_notes']], [['sort' => 'id; DROP TABLE users']], [['per_page' => 99999]], [['page' => 0]], [['page' => 100001]], [['financial_category_id' => 1]], [['status' => ['open']]]];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_are_rejected_for_screen_and_export(array $filters): void
    {
        $query = http_build_query($filters);
        $this->getJson('/admin/reports/orders?'.$query)->assertUnprocessable();
        $this->getJson('/admin/reports/orders/export?'.$query)->assertUnprocessable();
    }

    public function test_guest_and_unknown_routes_are_protected_and_reports_have_no_write_routes(): void
    {
        $this->app['auth']->forgetGuards();
        $this->get('/admin/reports')->assertRedirect('/login');
        $this->get('/admin/reports/orders/export')->assertRedirect('/login');
        $this->actingAs($this->admin);
        $this->getJson('/admin/reports/unknown')->assertNotFound()->assertExactJson(['message' => 'Recurso não encontrado.']);
        $this->post('/admin/reports/orders')->assertMethodNotAllowed();
    }

    public function test_csv_reads_multiple_bounded_chunks_without_relation_queries(): void
    {
        $template = $this->order()->getAttributes();
        unset($template['id']);
        $records = [];
        for ($i = 1; $i <= 502; $i++) {
            $records[] = [...$template, 'order_number' => 'CSV-BULK-'.str_pad((string) $i, 6, '0', STR_PAD_LEFT)];
        }
        foreach (array_chunk($records, 100) as $chunk) {
            DB::table('service_orders')->insert($chunk);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get('/admin/reports/orders/export')->assertOk();
        $csv = $response->streamedContent();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame(502, substr_count($csv, 'CSV-BULK-'));
        $chunks = array_values(array_filter($queries, fn ($q) => str_contains($q['query'], 'limit 500')));
        $this->assertCount(2, $chunks);
        foreach ($chunks as $query) {
            $this->assertStringNotContainsString('offset', $query['query']);
        }
    }

    public function test_reference_suggestions_and_customer_validation_do_not_expose_foreign_customers(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $mine = $this->order(technician: $tech);
        $other = $this->order();
        $this->actingAs($tech);
        $this->get('/admin/reports/orders')->assertOk()->assertSee($mine->customer->name)->assertDontSee($other->customer->name);
        $this->getJson('/admin/reports/orders?customer_id='.$other->customer_id)->assertUnprocessable();
        $this->get('/admin/reports/orders?customer_id='.$mine->customer_id)->assertOk()->assertSee($mine->order_number);
    }

    public function test_maintenance_returns_are_not_inferred_from_unrelated_diagnosis_visits(): void
    {
        $equipment = Equipment::factory()->create();
        $this->order(['service_type' => 'diagnosis'], $equipment);
        $this->order(['service_type' => 'diagnosis'], $equipment);
        $this->assertSame('0', $this->table('equipment')->metrics['Equipamentos com retorno para manutenção']);
        $this->order(['service_type' => 'repair'], $equipment);
        $this->order(['service_type' => 'maintenance'], $equipment);
        $this->assertSame('1', $this->table('equipment')->metrics['Equipamentos com retorno para manutenção']);
    }

    public function test_finished_activities_use_their_real_finish_date_without_inventing_service_execution(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $order = $this->order(['created_at' => '2026-11-01'], technician: $tech);
        foreach (['2026-11-30 11:00:00', '2026-12-08 11:00:00', null] as $finish) {
            $order->workLogs()->create(['technician_id' => $tech->id, 'description' => 'Atividade real', 'work_started_at' => '2026-11-30 10:00:00', 'work_finished_at' => $finish]);
        }
        $this->assertSame('1', $this->table('overview')->metrics['Atividades técnicas finalizadas no período']);
        $this->assertSame('0', $this->table('overview')->metrics['Serviços de orçamento concluídos no período']);
    }

    public function test_reports_do_not_mutate_records_and_main_queries_have_no_n_plus_one(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $this->order(technician: $tech);
        $this->product();
        $sections = ['overview', 'orders', 'customers', 'equipment', 'team', 'stock', 'movements', 'reservations', 'financial', 'accounts'];
        $measure = function () use ($sections) {
            $counts = [];
            foreach ($sections as $section) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->table($section)->query->paginate(15);
                $queries = DB::getQueryLog();
                DB::disableQueryLog();
                $counts[$section] = count($queries);
                foreach ($queries as $query) {
                    $this->assertMatchesRegularExpression('/^select\b/i', $query['query']);
                }
            }

            return $counts;
        };
        $before = $measure();
        for ($i = 0; $i < 16; $i++) {
            $this->order(technician: $tech);
            $this->product();
        }
        $this->assertSame($before, $measure());
        $this->assertLessThanOrEqual(18, max($before));
        $this->assertDatabaseCount('service_orders', 17);
        $this->assertDatabaseCount('stock_balances', 0);
        $this->assertDatabaseCount('financial_entries', 0);
    }
}
