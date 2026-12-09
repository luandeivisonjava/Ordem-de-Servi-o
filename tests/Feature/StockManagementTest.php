<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ServiceOrder;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\ServiceOrders\OrderQuotes;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Stock\StockService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StockManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite em memória obrigatório.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
    }

    private function product(string $unit = 'PC'): Product
    {
        $category = ProductCategory::create(['name' => 'Categoria '.Str::random(8), 'is_active' => true]);

        return Product::create(['product_category_id' => $category->id, 'code' => Str::upper(Str::random(10)), 'name' => 'Produto de teste', 'unit_of_measure' => $unit, 'sale_price' => '10.00', 'reference_cost' => '5.00', 'is_active' => true]);
    }

    private function payload(array $extra = []): array
    {
        return ['operation_key' => (string) Str::uuid(), 'confirmed' => true, 'description' => 'Justificativa de teste', ...$extra];
    }

    private function operation(string $action, Product $product, string $quantity, array $extra = [], ?ServiceOrder $order = null): StockMovement
    {
        return app(StockService::class)->perform($this->admin, $action, $this->payload(['product_id' => $product->id, 'quantity' => $quantity, ...$extra]), $order);
    }

    private function order(Product $product, string $status = 'approved', ?User $tech = null): ServiceOrder
    {
        $equipment = Equipment::factory()->create();
        $order = app(OrderWorkflow::class)->open($this->admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Falha', 'service_type' => 'repair', 'priority' => 'normal', 'assigned_technician_id' => $tech?->id]);
        DB::table('service_orders')->where('id', $order->id)->update(['status' => $status]);
        $quote = $order->quotes()->create(['version' => 1, 'subtotal' => '100.00', 'discount' => '0.00', 'total' => '100.00', 'status' => $status === 'awaiting_approval' ? 'pending' : 'approved', 'prepared_by' => $this->admin->id]);
        $quote->items()->create(['product_id' => $product->id, 'item_type' => 'part', 'description' => 'Produto orçado', 'quantity' => 10, 'unit_price' => '10.00', 'total' => '100.00', 'unit_of_measure_snapshot' => $product->unit_of_measure->value]);

        return $order->refresh();
    }

    private function reserve(Product $product, ServiceOrder $order, string $quantity): StockReservation
    {
        $this->operation('reserve', $product, $quantity, ['quote_item_id' => $order->quotes()->latest('id')->first()->items()->value('id')], $order);

        return $order->stockReservations()->latest('id')->first();
    }

    private function expectValidation(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Esperava rejeição de estoque.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_entries_exits_adjustments_and_minimum_keep_exact_balances_and_costs(): void
    {
        $p = $this->product('KG');
        $entry = $this->operation('entry', $p, '2,350', ['unit_cost' => '2.55', 'total_cost' => '9999']);
        $this->assertSame('5.99', $entry->total_cost);
        $this->operation('exit', $p, '0.750');
        $this->operation('adjustment_in', $p, '0.100');
        $this->operation('adjustment_out', $p, '0.050');
        $balance = $p->stockBalance()->sole();
        $this->assertSame('1.650', $balance->quantity_on_hand);
        $this->assertSame('0.000', $balance->quantity_reserved);
        app(StockService::class)->minimum($this->admin, $p, '1.650');
        $this->assertSame('1.650', $balance->fresh()->minimum_quantity);
        $this->assertDatabaseCount('stock_movements', 4);
        $this->expectValidation(fn () => $this->operation('entry', $p, '1', ['unit_cost' => 1.5]));
        $this->get(route('admin.stock.index', ['stock_status' => 'low']))->assertOk()->assertSee($p->code);
        $this->get(route('admin.stock.products.show', $p))->assertOk()->assertSee('1,650');
        $this->get(route('admin.products.show', $p->id))->assertOk()->assertSee('Estoque do produto');
    }

    public function test_no_automatic_balance_and_initial_balance_requires_first_movement(): void
    {
        $p = $this->product();
        $this->assertDatabaseCount('stock_balances', 0);
        $this->get(route('admin.stock.index'))->assertOk();
        $this->assertDatabaseCount('stock_balances', 0);
        $this->operation('initial_balance', $p, '10');
        $this->expectValidation(fn () => $this->operation('initial_balance', $p, '2'));
        $this->assertSame('10.000', $p->stockBalance()->sole()->quantity_on_hand);
        $this->assertDatabaseCount('stock_movements', 1);
        $movement = StockMovement::first();
        $this->put('/admin/stock/movements/'.$movement->id, ['quantity' => '99'])->assertNotFound();
        $this->delete('/admin/stock/movements/'.$movement->id)->assertNotFound();
    }

    public function test_manual_operations_are_idempotent_and_modified_replays_are_rejected(): void
    {
        $p = $this->product();
        $data = $this->payload(['product_id' => $p->id, 'quantity' => '5']);
        $service = app(StockService::class);
        $first = $service->perform($this->admin, 'entry', $data);
        $second = $service->perform($this->admin, 'entry', $data);
        $this->assertSame($first->id, $second->id);
        $this->assertSame('5.000', $p->stockBalance()->sole()->quantity_on_hand);
        $this->expectValidation(fn () => $service->perform($this->admin, 'entry', [...$data, 'quantity' => '6']));
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_reservations_do_not_reduce_physical_stock_and_exits_cannot_commit_reserved_stock(): void
    {
        $p = $this->product();
        $this->operation('entry', $p, '10');
        $order = $this->order($p);
        $res = $this->reserve($p, $order, '6');
        $b = $p->stockBalance()->sole();
        $this->assertSame('10.000', $b->quantity_on_hand);
        $this->assertSame('6.000', $b->quantity_reserved);
        $this->expectValidation(fn () => $this->operation('exit', $p, '5'));
        $this->expectValidation(fn () => $this->operation('adjustment_out', $p, '5'));
        $this->expectValidation(fn () => $this->reserve($p, $this->order($p), '5'));
        $this->operation('release', $p, '1', ['reservation_id' => $res->id], $order);
        $this->assertSame('released', $res->fresh()->status);
        $this->assertSame('0.000', $b->fresh()->quantity_reserved);
        $this->assertSame('10.000', $b->fresh()->quantity_on_hand);
    }

    public function test_partial_consumption_and_release_preserve_previous_use_and_return_limit(): void
    {
        $p = $this->product();
        $this->operation('entry', $p, '10');
        $order = $this->order($p, 'in_progress');
        $res = $this->reserve($p, $order, '6');
        $consumption = $this->operation('consume', $p, '2', ['reservation_id' => $res->id], $order);
        $this->assertSame('partially_consumed', $res->fresh()->status);
        $this->assertSame(4000, $res->fresh()->remaining());
        $this->assertSame('8.000', $p->stockBalance()->sole()->quantity_on_hand);
        $this->assertSame('4.000', $p->stockBalance()->sole()->quantity_reserved);
        $this->operation('release', $p, '1', ['reservation_id' => $res->id], $order);
        $this->assertSame('2.000', $res->fresh()->quantity_consumed);
        $this->operation('return', $p, '1', ['original_movement_id' => $consumption->id], $order);
        $this->expectValidation(fn () => $this->operation('return', $p, '2', ['original_movement_id' => $consumption->id], $order));
        $this->operation('return', $p, '1', ['original_movement_id' => $consumption->id], $order);
        $this->assertSame('10.000', $p->stockBalance()->sole()->quantity_on_hand);
        $this->assertSame('0.000', $p->stockBalance()->sole()->quantity_reserved);
        $this->assertSame('2.000', $consumption->fresh()->quantity);
    }

    public function test_consumption_replay_and_total_consumption_close_reservation_once(): void
    {
        $p = $this->product();
        $this->operation('entry', $p, '5');
        $order = $this->order($p, 'in_progress');
        $res = $this->reserve($p, $order, '5');
        $data = $this->payload(['reservation_id' => $res->id, 'quantity' => '5']);
        $service = app(StockService::class);
        $first = $service->perform($this->admin, 'consume', $data, $order);
        $second = $service->perform($this->admin, 'consume', $data, $order);
        $this->assertSame($first->id, $second->id);
        $this->assertSame('consumed', $res->fresh()->status);
        $this->assertSame('0.000', $p->stockBalance()->sole()->quantity_on_hand);
        $this->assertSame('0.000', $p->stockBalance()->sole()->quantity_reserved);
        $this->expectValidation(fn () => $this->operation('consume', $p, '1', ['reservation_id' => $res->id], $order));
    }

    public function test_direct_consumption_requires_exception_and_free_stock_and_no_matching_reservation(): void
    {
        $p = $this->product();
        $this->operation('entry', $p, '5');
        $order = $this->order($p, 'in_progress');
        $this->expectValidation(fn () => $this->operation('consume', $p, '1', [], $order));
        $this->expectValidation(fn () => $this->operation('consume', $p, '6', ['direct_confirmed' => true], $order));
        $this->reserve($p, $order, '2');
        $this->expectValidation(fn () => $this->operation('consume', $p, '1', ['direct_confirmed' => true], $order));
        $other = $this->order($p, 'in_progress');
        $this->operation('consume', $p, '3', ['direct_confirmed' => true], $other);
        $this->assertSame('2.000', $p->stockBalance()->sole()->quantity_on_hand);
    }

    public function test_unquoted_reservation_is_explicit_admin_exception_but_pending_quote_item_is_blocked(): void
    {
        $p = $this->product();
        $this->operation('entry', $p, '10');
        $order = $this->order($p, 'awaiting_approval');
        $this->expectValidation(fn () => $this->reserve($p, $order, '1'));
        $this->expectValidation(fn () => $this->operation('reserve', $p, '1', [], $order));
        $this->operation('reserve', $p, '1', ['unquoted_confirmed' => true], $order);
        $this->assertSame('1.000', $p->stockBalance()->sole()->quantity_reserved);
    }

    public function test_workflow_cancellation_releases_only_remaining_reservation_and_keeps_consumption(): void
    {
        $p = $this->product();
        $this->operation('entry', $p, '10');
        $order = $this->order($p, 'in_progress');
        $res = $this->reserve($p, $order, '5');
        $use = $this->operation('consume', $p, '2', ['reservation_id' => $res->id], $order);
        app(OrderWorkflow::class)->transition($order, $this->admin, ['status' => 'cancelled', 'notes' => 'Cliente cancelou.']);
        $this->assertSame('8.000', $p->stockBalance()->sole()->quantity_on_hand);
        $this->assertSame('0.000', $p->stockBalance()->sole()->quantity_reserved);
        $this->assertSame('2.000', $res->fresh()->quantity_consumed);
        $this->assertSame('3.000', $res->fresh()->quantity_released);
        $this->assertNotNull($use->fresh());
        $this->assertSame(1, StockMovement::where('movement_type', 'reservation_release')->count());
        $this->assertSame('cancelled', $order->fresh()->status->value);
    }

    public function test_technician_completion_releases_unused_materials_and_no_stock_event_reaches_portal(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $p = $this->product();
        $this->operation('entry', $p, '10');
        $order = $this->order($p, 'quality_check', $tech);
        DB::table('service_orders')->where('id', $order->id)->update(['status' => 'approved']);
        $res = $this->reserve($p, $order->refresh(), '4');
        DB::table('service_orders')->where('id', $order->id)->update(['status' => 'quality_check', 'quality_cycle' => 1, 'solution_description' => 'Solução']);
        $order->qualityChecks()->create(['quality_cycle' => 1, 'procedures' => 'Teste', 'result' => 'passed', 'checked_by' => $tech->id, 'checked_at' => now()]);
        app(OrderWorkflow::class)->transition($order, $tech, ['status' => 'completed', 'final_result' => 'Aprovado']);
        $this->assertSame('released', $res->fresh()->status);
        $this->assertSame($tech->id, $res->fresh()->released_by);
        $user = User::factory()->create(['role' => 'customer']);
        $customer = Customer::findOrFail($order->customer_id);
        $customer->user_id = $user->id;
        $customer->save();
        $response = $this->actingAs($user)->get(route('portal.service-orders.show', $order))->assertOk()->assertDontSee('Materiais da OS');
        $this->assertCount(0, $response->viewData('histories')->filter(fn ($h) => $h->event_type === 'stock_movement'));
    }

    public function test_stock_failure_rolls_back_balance_reservation_and_history(): void
    {
        $p = $this->product();
        $this->operation('entry', $p, '10');
        $order = $this->order($p);
        DB::unprepared("CREATE TRIGGER reject_stock_movement BEFORE INSERT ON stock_movements BEGIN SELECT RAISE(ABORT, 'Audit failure'); END");
        try {
            $this->reserve($p, $order, '5');
            $this->fail('Esperava rollback.');
        } catch (QueryException) {
            $this->assertSame('0.000', $p->stockBalance()->sole()->quantity_reserved);
            $this->assertDatabaseCount('stock_reservations', 0);
            $this->assertDatabaseCount('stock_movements', 1);
        } finally {
            DB::unprepared('DROP TRIGGER reject_stock_movement');
        }
    }

    public function test_inactive_products_block_new_use_but_historical_return_and_release_remain_possible(): void
    {
        $p = $this->product();
        $this->operation('entry', $p, '10');
        $order = $this->order($p, 'in_progress');
        $res = $this->reserve($p, $order, '3');
        $use = $this->operation('consume', $p, '1', ['reservation_id' => $res->id], $order);
        $p->update(['is_active' => false]);
        $this->expectValidation(fn () => $this->operation('entry', $p, '1'));
        $this->expectValidation(fn () => $this->operation('consume', $p, '1', ['reservation_id' => $res->id], $order));
        $this->operation('release', $p, '1', ['reservation_id' => $res->id], $order);
        $this->operation('return', $p, '1', ['original_movement_id' => $use->id], $order);
        $this->assertSame('10.000', $p->stockBalance()->sole()->quantity_on_hand);
    }

    public function test_workflow_failure_rolls_back_every_release_and_cancellation_together(): void
    {
        $first = $this->product();
        $second = $this->product();
        $this->operation('entry', $first, '10');
        $this->operation('entry', $second, '10');
        $order = $this->order($first, 'in_progress');
        $one = $this->reserve($first, $order, '4');
        $this->operation('reserve', $second, '3', ['unquoted_confirmed' => true], $order);
        DB::unprepared("CREATE TRIGGER reject_second_release BEFORE INSERT ON stock_movements WHEN NEW.movement_type='reservation_release' AND NEW.product_id=".$second->id." BEGIN SELECT RAISE(ABORT, 'Release failure'); END");
        try {
            app(OrderWorkflow::class)->transition($order, $this->admin, ['status' => 'cancelled', 'notes' => 'Cancelamento de teste']);
            $this->fail('Esperava rollback do cancelamento inteiro.');
        } catch (QueryException) {
            $this->assertSame('in_progress', $order->fresh()->status->value);
            $this->assertSame('active', $one->fresh()->status);
            $this->assertSame('4.000', $first->stockBalance()->sole()->quantity_reserved);
            $this->assertSame('3.000', $second->stockBalance()->sole()->quantity_reserved);
            $this->assertSame(0, StockMovement::where('movement_type', 'reservation_release')->count());
        } finally {
            DB::unprepared('DROP TRIGGER reject_second_release');
        }
    }

    public function test_fractional_cost_returns_never_exceed_original_rounded_cost(): void
    {
        $p = $this->product('KG');
        $this->operation('entry', $p, '0.003');
        $order = $this->order($p, 'in_progress');
        $use = $this->operation('consume', $p, '0.003', ['direct_confirmed' => true], $order);
        foreach (range(1, 3) as $i) {
            $this->operation('return', $p, '0.001', ['original_movement_id' => $use->id], $order);
        }
        $this->assertSame('0.02', $use->total_cost);
        $cents = 0;
        foreach ($use->returns as $return) {
            $cents += OrderQuotes::cents($return->total_cost);
        }$this->assertSame(2, $cents);
        $this->assertSame('0.003', $p->stockBalance()->sole()->quantity_on_hand);
    }

    public static function roles(): array
    {
        return array_map(fn ($role) => [$role->value], UserRole::cases());
    }

    #[DataProvider('roles')]
    public function test_http_permissions_and_technician_scope_are_enforced(string $role): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $p = $this->product();
        $this->operation('entry', $p, '10');
        $order = $this->order($p, 'in_progress');
        $res = $this->reserve($p, $order, '4');
        $this->actingAs($actor);
        $read = $role !== 'customer';
        $manage = in_array($role, ['admin', 'attendant'], true);
        foreach (['admin.stock.index', 'admin.stock.movements', 'admin.stock.reservations'] as $route) {
            $this->get(route($route))->assertStatus($read ? 200 : 403);
        }
        $this->get(route('admin.stock.operations.create'))->assertStatus($manage ? 200 : 403);
        $this->post(route('admin.stock.operations.store'), $this->payload(['action' => 'entry', 'product_id' => $p->id, 'quantity' => '1']))->assertStatus($manage ? 302 : 403);
        $this->put(route('admin.stock.minimum', $p), ['minimum_quantity' => '1'])->assertStatus($role === 'admin' ? 302 : 403);
        if ($role !== 'admin') {
            $this->post(route('admin.stock.operations.store'), $this->payload(['action' => 'adjustment_in', 'product_id' => $p->id, 'quantity' => '1']))->assertForbidden();
        }
        if ($role === 'technician') {
            $this->get(route('admin.stock.orders.show', $order))->assertForbidden();
            $this->assertSame(0, $this->get(route('admin.stock.reservations'))->viewData('reservations')->total());
            $this->post(route('admin.stock.orders.consume', $order), $this->payload(['reservation_id' => $res->id, 'quantity' => '1']))->assertForbidden();
            DB::table('service_orders')->where('id', $order->id)->update(['assigned_technician_id' => $actor->id]);
            $this->post(route('admin.stock.orders.consume', $order), $this->payload(['reservation_id' => $res->id, 'quantity' => '1']))->assertSessionHasNoErrors();
            $this->post(route('admin.stock.orders.consume', $order), $this->payload(['product_id' => $p->id, 'quantity' => '1', 'direct_confirmed' => true]))->assertSessionHasErrors('stock');
        }
    }

    public function test_unit_change_confirmation_constraints_and_http_replay_are_protected(): void
    {
        $p = $this->product();
        $data = $this->payload(['action' => 'entry', 'product_id' => $p->id, 'quantity' => '4']);
        $this->post(route('admin.stock.operations.store'), [...$data, 'confirmed' => false])->assertSessionHasErrors('confirmed');
        $this->post(route('admin.stock.operations.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.stock.operations.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('stock_movements', 1);
        $this->put(route('admin.products.update', $p->id), ['category_id' => $p->product_category_id, 'code' => $p->code, 'name' => $p->name, 'sale_price' => '10.00', 'reference_cost' => '5.00', 'is_active' => 1, 'unit_of_measure' => 'KG'])->assertSessionHasErrors('unit_of_measure');
        $this->post(route('admin.stock.operations.store'), ['action' => 'reserve'])->assertForbidden();
        $this->get(route('admin.stock.index', ['sort' => 'drop table', 'page' => -1]))->assertSessionHasErrors(['sort', 'page']);
        $this->expectException(QueryException::class);
        DB::table('stock_balances')->where('product_id', $p->id)->update(['quantity_reserved' => '5.000']);
    }
}
