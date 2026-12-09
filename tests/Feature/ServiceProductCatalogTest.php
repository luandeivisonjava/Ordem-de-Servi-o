<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderQuoteItem;
use App\Models\User;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Support\Catalog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ServiceProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite em memória obrigatório. Nenhuma migration executada.');
        }
    }

    private function actor(UserRole $role = UserRole::Admin): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function category(string $key, array $extra = [])
    {
        return Catalog::definition($key)['categoryModel']::create(['name' => 'Categoria '.Str::random(8), 'is_active' => true, ...$extra]);
    }

    private function payload(string $key, array $extra = []): array
    {
        return ['category_id' => $this->category($key)->id, 'code' => 'CODE-'.Str::upper(Str::random(8)), 'name' => 'Registro do catálogo', 'is_active' => 1,
            ...($key === 'services' ? ['price' => '100.25'] : ['sale_price' => '90.50', 'reference_cost' => '50.10', 'unit_of_measure' => 'PC']), ...$extra];
    }

    private function item(string $key, array $extra = [])
    {
        $catalog = Catalog::definition($key);
        $data = $this->payload($key, $extra);
        $data[$catalog['foreignKey']] = $data['category_id'];
        unset($data['category_id']);

        return $catalog['model']::create($data);
    }

    private function order(): ServiceOrder
    {
        $actor = $this->actor();
        $this->actingAs($actor);
        $equipment = Equipment::factory()->create();
        $order = app(OrderWorkflow::class)->open($actor, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'service_type' => 'repair', 'priority' => 'normal', 'reported_problem' => 'Falha de teste']);
        DB::table('service_orders')->where('id', $order->id)->update(['status' => 'under_evaluation']);
        $order->assessments()->create(['technician_id' => $actor->id, 'diagnosis' => 'Diagnóstico de teste', 'assessed_at' => now()]);

        return $order->refresh();
    }

    private function prepare(ServiceOrder $order, array $items, array $extra = [])
    {
        return $this->post(route('admin.service-orders.prepare', $order), ['items' => $items, ...$extra]);
    }

    public static function catalogs(): array
    {
        return [['services'], ['products']];
    }

    #[DataProvider('catalogs')]
    public function test_categories_are_independent_unique_editable_and_inactivation_requires_confirmation(string $key): void
    {
        $catalog = Catalog::definition($key);
        $route = 'admin.'.$catalog['categoryRoute'];
        $this->actingAs($this->actor(UserRole::Attendant));
        $this->post(route($route.'.store'), ['name' => 'Eletrônica', 'is_active' => 1])->assertSessionHasNoErrors();
        $category = $catalog['categoryModel']::sole();
        $this->post(route($route.'.store'), ['name' => ' ELETRONICA ', 'is_active' => 1])->assertSessionHasErrors('name_key');
        $this->put(route($route.'.update', $category->id), ['name' => 'Eletrônica revisada', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->put(route($route.'.update', $category->id), ['name' => 'Eletrônica revisada', 'is_active' => 0])->assertSessionHasErrors('deactivation_confirmed');
        $this->put(route($route.'.update', $category->id), ['name' => 'Eletrônica revisada', 'is_active' => 0, 'deactivation_confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertFalse($category->fresh()->is_active);
        $other = Catalog::definition($key === 'services' ? 'products' : 'services');
        $other['categoryModel']::create(['name' => 'Eletrônica revisada', 'is_active' => true]);
        $this->get(route($route.'.index'))->assertOk()->assertSee('Eletrônica revisada');
        $this->get(route($route.'.edit', $category->id))->assertOk();
        $this->delete(route($route.'.update', $category->id))->assertStatus(405);
    }

    #[DataProvider('catalogs')]
    public function test_item_create_edit_details_and_confirmed_inactivation(string $key): void
    {
        $catalog = Catalog::definition($key);
        $data = $this->payload($key, ['code' => ' lower-100 ', 'warranty_days' => 0]);
        $this->actingAs($this->actor(UserRole::Attendant))->post(route('admin.'.$key.'.store'), $data + ['id' => 999, 'unexpected' => 'ignored'])->assertSessionHasNoErrors();
        $record = $catalog['model']::sole();
        $this->assertSame('LOWER-100', $record->code);
        $this->assertNotSame(999, $record->id);
        $this->get(route('admin.'.$key.'.show', $record->id))->assertOk()->assertSee('LOWER-100');
        $this->get(route('admin.'.$key.'.edit', $record->id))->assertOk();
        $this->put(route('admin.'.$key.'.update', $record->id), [...$data, 'name' => 'Nome revisado', 'is_active' => 0])->assertSessionHasErrors('deactivation_confirmed');
        $this->put(route('admin.'.$key.'.update', $record->id), [...$data, 'name' => 'Nome revisado', 'is_active' => 0, 'deactivation_confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertFalse($record->fresh()->is_active);
        $this->assertSame('Nome revisado', $record->fresh()->name);
        $this->delete(route('admin.'.$key.'.update', $record->id))->assertStatus(405);
        $this->put(route('admin.'.$key.'.update', 0), $data)->assertNotFound();
    }

    #[DataProvider('catalogs')]
    public function test_codes_remain_unique_inactive_categories_block_new_links_and_old_links_remain_visible(string $key): void
    {
        $record = $this->item($key);
        $catalog = Catalog::definition($key);
        $category = $record->category;
        $this->actingAs($this->actor());
        $this->post(route('admin.'.$key.'.store'), $this->payload($key, ['code' => strtolower($record->code)]))->assertSessionHasErrors('code');
        $category->update(['is_active' => false]);
        $this->post(route('admin.'.$key.'.store'), $this->payload($key, ['category_id' => $category->id]))->assertSessionHasErrors('category_id');
        $this->put(route('admin.'.$key.'.update', $record->id), $this->payload($key, ['category_id' => $category->id, 'code' => $record->code]))->assertSessionHasNoErrors();
        $other = $this->category($key, ['is_active' => false]);
        $this->put(route('admin.'.$key.'.update', $record->id), $this->payload($key, ['category_id' => $other->id, 'code' => $record->code]))->assertSessionHasErrors('category_id');
        $this->get(route('admin.'.$key.'.show', $record->id))->assertOk()->assertSee($category->name)->assertSee('(inativa)');
        try {
            $category->delete();
            $this->fail('Categoria vinculada não pode ser excluída.');
        } catch (QueryException) {
            $this->assertDatabaseHas($category->getTable(), ['id' => $category->id]);
        }
    }

    public function test_product_barcode_is_unique_when_present_and_multiple_nulls_are_allowed(): void
    {
        $this->item('products', ['barcode' => 'ABC123']);
        $this->actingAs($this->actor());
        $this->post(route('admin.products.store'), $this->payload('products', ['barcode' => 'abc123']))->assertSessionHasErrors('barcode');
        $this->post(route('admin.products.store'), $this->payload('products', ['barcode' => null]))->assertSessionHasNoErrors();
        $this->post(route('admin.products.store'), $this->payload('products', ['barcode' => null]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('products', 3);
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_catalog_inputs_are_rejected(string $key, string $field, mixed $value): void
    {
        $this->actingAs($this->actor())->post(route('admin.'.$key.'.store'), $this->payload($key, [$field => $value]))->assertSessionHasErrors($field);
        $this->assertDatabaseCount($key, 0);
    }

    public static function invalidInputs(): array
    {
        return [['services', 'price', '-1.00'], ['services', 'price', '1.001'], ['services', 'reference_cost', '-0.01'], ['services', 'estimated_duration_minutes', 0],
            ['services', 'warranty_days', -1], ['services', 'category_id', 999], ['products', 'sale_price', '-1.00'], ['products', 'reference_cost', '-1.00'],
            ['products', 'sale_price', '1e3'], ['products', 'unit_of_measure', 'INVALID'], ['products', 'warranty_days', -1], ['products', 'category_id', 999]];
    }

    public static function permissions(): array
    {
        $cases = [];
        foreach (['services', 'products'] as $key) {
            foreach (UserRole::cases() as $role) {
                $cases[] = [$key, $role->value];
            }
        }

        return $cases;
    }

    #[DataProvider('permissions')]
    public function test_policies_protect_every_catalog_endpoint(string $key, string $role): void
    {
        $record = $this->item($key);
        $category = $record->category;
        $catalog = Catalog::definition($key);
        $this->actingAs($this->actor(UserRole::from($role)));
        $read = $role !== 'customer';
        $write = in_array($role, ['admin', 'attendant'], true);
        $this->get(route('admin.'.$key.'.index'))->assertStatus($read ? 200 : 403);
        $this->get(route('admin.'.$key.'.show', $record->id))->assertStatus($read ? 200 : 403);
        $this->get(route('admin.'.$key.'.create'))->assertStatus($write ? 200 : 403);
        $this->get(route('admin.'.$key.'.edit', $record->id))->assertStatus($write ? 200 : 403);
        $categoryRoute = 'admin.'.$catalog['categoryRoute'];
        $this->get(route($categoryRoute.'.index'))->assertStatus($read ? 200 : 403);
        $this->get(route($categoryRoute.'.create'))->assertStatus($write ? 200 : 403);
        $this->get(route($categoryRoute.'.edit', $category->id))->assertStatus($write ? 200 : 403);
        if (! $write) {
            $this->post(route('admin.'.$key.'.store'), $this->payload($key))->assertForbidden();
            $this->put(route('admin.'.$key.'.update', $record->id), $this->payload($key))->assertForbidden();
            $this->post(route($categoryRoute.'.store'), ['name' => 'Categoria proibida', 'is_active' => 1])->assertForbidden();
            $this->put(route($categoryRoute.'.update', $category->id), ['name' => 'Categoria proibida', 'is_active' => 0, 'deactivation_confirmed' => 1])->assertForbidden();
        }
    }

    #[DataProvider('catalogs')]
    public function test_search_filters_ordering_pagination_counts_and_eager_loading(string $key): void
    {
        $category = $this->category($key);
        $this->actingAs($this->actor());
        foreach (range(1, 17) as $i) {
            $this->item($key, ['category_id' => $category->id, 'code' => sprintf('ITEM-%03d', $i), 'name' => 'Catálogo '.$i, 'is_active' => $i !== 17]);
        }
        $response = $this->get(route('admin.'.$key.'.index'))->assertOk();
        $this->assertCount(15, $response->viewData('records'));
        $this->assertSame(17, $response->viewData('records')->total());
        $this->assertTrue($response->viewData('records')->first()->relationLoaded('category'));
        $filtered = $this->get(route('admin.'.$key.'.index', ['search' => 'ITEM-017', 'category_id' => $category->id, 'is_active' => 0, 'sort' => 'code']))->assertOk();
        $this->assertSame(1, $filtered->viewData('records')->total());
        $this->assertSame(1, $filtered->viewData('counts')[0]);
        $this->get(route('admin.'.$key.'.index', ['sort' => 'drop table', 'page' => -1, 'category_id' => 999]))->assertSessionHasErrors(['sort', 'page', 'category_id']);
        $this->get(route('admin.'.$key.'.index', ['search' => '%']))->assertOk()->assertDontSee('ITEM-017');
    }

    public function test_quote_catalog_selection_uses_server_snapshots_and_defaults_but_allows_authorized_price_override(): void
    {
        $order = $this->order();
        $service = $this->item('services', ['name' => 'Serviço original', 'description' => 'Procedimento original', 'price' => '10.10']);
        $product = $this->item('products', ['name' => 'Peça original', 'description' => 'Descrição original', 'sale_price' => '20.20', 'unit_of_measure' => 'KIT']);
        $this->prepare($order, [['item_type' => 'service', 'service_id' => $service->id, 'quantity' => 2], ['item_type' => 'part', 'product_id' => $product->id, 'description' => 'Nome manipulado', 'quantity' => 3, 'unit_price' => '19.99', 'total' => '999.99'], ['item_type' => 'service', 'description' => 'Item personalizado', 'quantity' => 1, 'unit_price' => '0.10']], ['discount' => '0.07', 'total' => '1.00'])->assertSessionHasNoErrors();
        $quote = $order->quotes()->sole();
        $items = $quote->items()->orderBy('id')->get();
        $this->assertSame('80.27', $quote->subtotal);
        $this->assertSame('80.20', $quote->total);
        $this->assertSame('Serviço original', $items[0]->description);
        $this->assertSame('Procedimento original', $items[0]->item_description_snapshot);
        $this->assertSame('10.10', $items[0]->unit_price);
        $this->assertSame($service->id, $items[0]->service->id);
        $this->assertSame('Peça original', $items[1]->item_name_snapshot);
        $this->assertSame('KIT', $items[1]->unit_of_measure_snapshot);
        $this->assertSame($product->id, $items[1]->product->id);
        $this->assertSame('19.99', $items[1]->unit_price);
        $this->assertNull($items[2]->service_id);
        $this->assertNull($items[2]->product_id);
        $this->get(route('admin.service-orders.show', $order))->assertOk()->assertSee('Procedimento original')->assertSee('KIT')->assertSee('Item personalizado');
    }

    public function test_renaming_repricing_and_inactivating_catalog_preserves_quotes_and_versions(): void
    {
        $order = $this->order();
        $product = $this->item('products', ['name' => 'Nome histórico', 'description' => 'Texto histórico', 'sale_price' => '20.20']);
        $this->prepare($order, [['item_type' => 'part', 'product_id' => $product->id, 'quantity' => 2]])->assertSessionHasNoErrors();
        $first = $order->quotes()->sole();
        $item = $first->items()->sole();
        $before = $item->getAttributes();
        $product->update(['name' => 'Nome novo', 'description' => 'Texto novo', 'sale_price' => '99.99', 'is_active' => false]);
        $this->assertSame($before, $item->fresh()->getAttributes());
        $this->get(route('admin.service-orders.show', $order))->assertOk()->assertSee('Nome histórico')->assertDontSee('Nome novo');
        $this->prepare($order, [['item_type' => 'part', 'product_id' => $product->id, 'quantity' => 2]])->assertSessionHasErrors('items');
        $this->assertSame('pending', $first->fresh()->status);
        $product->update(['is_active' => true]);
        $this->prepare($order, [['item_type' => 'part', 'product_id' => $product->id, 'quantity' => 1]])->assertSessionHasNoErrors();
        $this->assertSame('superseded', $first->fresh()->status);
        $this->assertSame('40.40', $first->fresh()->total);
        $this->assertSame('Nome novo', $order->quotes()->orderByDesc('version')->first()->items()->sole()->description);
        $this->assertSame($before, $item->fresh()->getAttributes());
        try {
            $product->delete();
            $this->fail('Produto histórico não pode ser excluído.');
        } catch (QueryException) {
            $this->assertDatabaseHas('products', ['id' => $product->id]);
        }
    }

    public function test_inactive_services_and_mismatched_or_double_links_are_rejected_atomically(): void
    {
        $order = $this->order();
        $service = $this->item('services', ['is_active' => false]);
        $product = $this->item('products');
        foreach ([
            ['item_type' => 'service', 'service_id' => $service->id],
            ['item_type' => 'part', 'service_id' => $service->id],
            ['item_type' => 'service', 'product_id' => $product->id],
            ['item_type' => 'service', 'service_id' => $service->id, 'product_id' => $product->id],
        ] as $item) {
            $this->prepare($order, [...[$item + ['quantity' => 1, 'unit_price' => '1.00']]])->assertSessionHasErrors('items');
        }
        $this->assertDatabaseCount('service_order_quotes', 0);
        $this->assertDatabaseCount('service_order_quote_items', 0);
        $this->prepare($order, [['item_type' => 'service', 'description' => 'Customizado', 'quantity' => 1]])->assertSessionHasErrors('items.0.unit_price');
    }

    public function test_catalog_lookup_is_limited_private_and_keeps_existing_quote_permissions(): void
    {
        $order = $this->order();
        $service = $this->item('services', ['reference_cost' => '55.10']);
        $response = $this->getJson(route('admin.service-orders.catalog-options', [$order, 'kind' => 'services', 'search' => $service->code]))->assertOk()->assertJsonCount(1, 'options');
        $response->assertJsonMissingPath('options.0.reference_cost')->assertJsonMissingPath('options.0.technical_specifications');
        foreach (range(1, 22) as $index) {
            $this->item('services');
        }
        $this->getJson(route('admin.service-orders.catalog-options', [$order, 'kind' => 'services']))->assertOk()->assertJsonCount(20, 'options');
        $service->update(['is_active' => false]);
        $this->getJson(route('admin.service-orders.catalog-options', [$order, 'kind' => 'services', 'search' => $service->code]))->assertOk()->assertJsonCount(0, 'options');
        foreach ([UserRole::Attendant, UserRole::Technician, UserRole::Finance, UserRole::Viewer, UserRole::Customer] as $role) {
            $this->actingAs($this->actor($role));
            $this->getJson(route('admin.service-orders.catalog-options', [$order, 'kind' => 'products']))->assertForbidden();
            $this->prepare($order, [['item_type' => 'service', 'description' => 'Tentativa', 'quantity' => 1, 'unit_price' => '1.00']])->assertForbidden();
        }
    }

    public function test_old_quote_items_remain_readable_without_catalog_and_new_migrations_are_reversible(): void
    {
        $order = $this->order();
        $this->prepare($order, [['item_type' => 'part', 'description' => 'Item legado', 'quantity' => 1, 'unit_price' => '8.90']])->assertSessionHasNoErrors();
        $item = ServiceOrderQuoteItem::sole();
        DB::table('service_order_quote_items')->where('id', $item->id)->update(['item_name_snapshot' => null]);
        $this->get(route('admin.service-orders.show', $order))->assertOk()->assertSee('Item legado');
        $snapshots = require database_path('migrations/2026_12_08_000010_add_catalog_snapshots_to_quote_items.php');
        $catalogs = require database_path('migrations/2026_12_08_000009_create_service_product_catalogs.php');
        $snapshots->down();
        $catalogs->down();
        $this->assertFalse(Schema::hasTable('products'));
        $this->assertDatabaseHas('service_order_quote_items', ['id' => $item->id, 'description' => 'Item legado', 'total' => '8.90']);
        $catalogs->up();
        $snapshots->up();
        $this->assertDatabaseCount('service_order_quote_items', 1);
    }
}
