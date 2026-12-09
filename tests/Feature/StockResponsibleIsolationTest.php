<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Stock\StockService;
use App\Services\Team\TeamAssignments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockResponsibleIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Memory-only test.');
        }
    }

    public function test_responsible_options_and_parameters_follow_current_order_scope(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Administrador do estoque']);
        $current = User::factory()->create(['role' => 'technician', 'name' => 'Técnico atual']);
        $related = User::factory()->create(['role' => 'technician', 'name' => 'Técnico com histórico permitido']);
        $unrelated = User::factory()->create(['role' => 'technician', 'name' => 'Colega sem vínculo autorizado']);
        $finance = User::factory()->create(['role' => 'finance']);
        $customer = User::factory()->create(['role' => 'customer']);
        $category = ProductCategory::create(['name' => 'Categoria de isolamento', 'is_active' => true]);
        $product = Product::create(['product_category_id' => $category->id, 'code' => 'ISOLATION', 'name' => 'Peça de isolamento', 'unit_of_measure' => 'PC', 'sale_price' => '10.00', 'reference_cost' => '5.00', 'is_active' => true]);
        $data = fn ($extra = []) => ['operation_key' => (string) Str::uuid(), 'confirmed' => true, 'description' => 'Operação de teste autorizada', ...$extra];
        $stock = app(StockService::class);
        $stock->perform($admin, 'entry', $data(['product_id' => $product->id, 'quantity' => '10']));
        $orders = [];
        foreach ([$related, $unrelated] as $technician) {
            $equipment = Equipment::factory()->create();
            $order = app(OrderWorkflow::class)->open($admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'assigned_technician_id' => $technician->id, 'reported_problem' => 'Falha', 'priority' => 'normal', 'service_type' => 'repair']);
            DB::table('service_orders')->where('id', $order->id)->update(['status' => 'in_progress']);
            $reservation = $stock->perform($admin, 'reserve', $data(['product_id' => $product->id, 'quantity' => '1', 'unquoted_confirmed' => true]), $order)->stock_reservation_id;
            $stock->perform($technician, 'consume', $data(['reservation_id' => $reservation, 'quantity' => '1']), $order);
            $orders[] = $order->refresh();
        }
        app(TeamAssignments::class)->assign($orders[0], $admin, ['assigned_technician_id' => $current->id, 'assignment_version' => $orders[0]->assignment_version, 'notes' => 'Transferência para continuidade do atendimento']);
        $response = $this->actingAs($current)->get(route('admin.stock.movements'));
        $response->assertOk()->assertSee($related->name)->assertDontSee($unrelated->name)->assertDontSee('R$');
        $this->assertTrue($response->viewData('users')->contains('id', $current->id));
        $this->assertFalse($response->viewData('users')->contains('id', $unrelated->id));
        $this->assertSame(['id', 'name'], array_keys($response->viewData('users')->first()->getAttributes()));
        $this->getJson(route('admin.stock.movements', ['performed_by' => $unrelated->id]))->assertUnprocessable()->assertJsonValidationErrors('performed_by');
        $this->getJson(route('admin.stock.movements', ['performed_by' => 999999]))->assertUnprocessable()->assertJsonValidationErrors('performed_by');
        $allowed = $this->get(route('admin.stock.movements', ['performed_by' => $related->id]))->assertOk();
        $this->assertSame(1, $allowed->viewData('movements')->total());
        $this->assertSame($orders[0]->id, $allowed->viewData('movements')->first()->service_order_id);
        $this->get(route('admin.stock.movements', ['performed_by' => $related->id, 'service_order_id' => $orders[1]->id]))->assertOk()
            ->assertViewHas('movements', fn ($rows) => $rows->isEmpty());
        foreach ([$admin, $finance] as $actor) {
            $response = $this->actingAs($actor)->get(route('admin.stock.movements', ['performed_by' => $unrelated->id]))->assertOk();
            $this->assertTrue($response->viewData('users')->contains('id', $unrelated->id));
            $this->assertSame(1, $response->viewData('movements')->total());
        }
        $this->actingAs($customer)->getJson(route('admin.stock.movements'))->assertForbidden();
    }
}
