<?php

namespace Tests\Feature;

use App\Enums\EquipmentStatus;
use App\Enums\EquipmentVoltage;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\User;
use Database\Seeders\EquipmentCategorySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EquipmentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite em memória obrigatório. Nenhuma migration executada.');
        }
    }

    private function staff(UserRole $role = UserRole::Admin): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(['customer_id' => Customer::factory()->create()->id, 'equipment_category_id' => EquipmentCategory::factory()->create()->id, 'name' => 'Geladeira da cozinha', 'brand' => 'Marca de teste', 'model' => 'Modelo 100', 'status' => 'active'], $overrides);
    }

    #[DataProvider('equipmentPermissions')]
    public function test_equipment_permissions_apply_to_every_route(string $role, bool $read, bool $write): void
    {
        $equipment = Equipment::factory()->create();
        $this->actingAs($this->staff(UserRole::from($role)));
        $this->get(route('admin.equipments.index'))->assertStatus($read ? 200 : 403);
        $this->get(route('admin.equipments.show', $equipment))->assertStatus($read ? 200 : 403);
        $this->get(route('admin.equipments.create'))->assertStatus($write ? 200 : 403);
        $this->get(route('admin.equipments.edit', $equipment))->assertStatus($write ? 200 : 403);
        if (! $write) {
            $this->post(route('admin.equipments.store'), $this->payload())->assertForbidden();
            $this->put(route('admin.equipments.update', $equipment), $this->payload())->assertForbidden();
            $this->assertDatabaseCount('equipments', 1);
        }
    }

    public static function equipmentPermissions(): array
    {
        return [['admin', true, true], ['attendant', true, true], ['finance', true, false], ['viewer', true, false], ['technician', false, false], ['customer', false, false]];
    }

    #[DataProvider('categoryPermissions')]
    public function test_category_permissions_are_enforced(string $role, bool $read, bool $write): void
    {
        $category = EquipmentCategory::factory()->create();
        $this->actingAs($this->staff(UserRole::from($role)));
        $this->get(route('admin.equipment-categories.index'))->assertStatus($read ? 200 : 403);
        $this->get(route('admin.equipment-categories.create'))->assertStatus($write ? 200 : 403);
        $this->get(route('admin.equipment-categories.edit', $category))->assertStatus($write ? 200 : 403);
        if (! $write) {
            $this->post(route('admin.equipment-categories.store'), ['name' => 'Nova categoria', 'icon' => 'box', 'status' => 'active'])->assertForbidden();
            $this->put(route('admin.equipment-categories.update', $category), ['name' => 'Outra categoria', 'icon' => 'box', 'status' => 'inactive'])->assertForbidden();
        }
    }

    public static function categoryPermissions(): array
    {
        return [['admin', true, true], ['attendant', true, false], ['finance', false, false], ['viewer', false, false], ['technician', false, false], ['customer', false, false]];
    }

    public function test_attendant_creates_and_edits_an_equipment(): void
    {
        $data = $this->payload(['voltage' => '220v', 'serial_number' => ' ab-100 ']);
        $this->actingAs($this->staff(UserRole::Attendant))->post(route('admin.equipments.store'), $data)->assertSessionHasNoErrors();
        $equipment = Equipment::sole();
        $this->assertSame('AB-100', $equipment->serial_number);
        $this->assertSame(EquipmentVoltage::V220, $equipment->voltage);
        $data['name'] = 'Geladeira atualizada';
        $this->put(route('admin.equipments.update', $equipment), $data)->assertRedirect(route('admin.equipments.show', $equipment))->assertSessionHasNoErrors();
        $this->assertSame('Geladeira atualizada', $equipment->fresh()->name);
    }

    public function test_customers_and_categories_must_exist(): void
    {
        $this->actingAs($this->staff())->post(route('admin.equipments.store'), $this->payload(['customer_id' => 999, 'equipment_category_id' => 999]))
            ->assertSessionHasErrors(['customer_id', 'equipment_category_id']);
        $this->assertDatabaseCount('equipments', 0);
    }

    public function test_inactive_category_is_rejected_for_new_equipment_but_preserved_on_existing(): void
    {
        $category = EquipmentCategory::factory()->create(['status' => 'inactive']);
        $data = $this->payload(['equipment_category_id' => $category->id]);
        $this->actingAs($this->staff())->post(route('admin.equipments.store'), $data)->assertSessionHasErrors('equipment_category_id');
        $equipment = Equipment::factory()->create(['equipment_category_id' => $category->id]);
        $this->put(route('admin.equipments.update', $equipment), array_replace($data, ['customer_id' => $equipment->customer_id]))
            ->assertSessionHasNoErrors();
        $other = Equipment::factory()->create();
        $this->put(route('admin.equipments.update', $other), array_replace($data, ['customer_id' => $other->customer_id]))
            ->assertSessionHasErrors('equipment_category_id');
        $this->get(route('admin.equipments.edit', $equipment))->assertOk()->assertSee($category->name);
    }

    public function test_duplicate_serial_is_blocked_per_customer_but_allowed_across_customers(): void
    {
        $data = $this->payload(['serial_number' => 'SERIAL-10']);
        $this->actingAs($this->staff())->post(route('admin.equipments.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.equipments.store'), array_replace($data, ['serial_number' => 'serial-10']))->assertSessionHasErrors('serial_number');
        $this->post(route('admin.equipments.store'), array_replace($data, ['customer_id' => Customer::factory()->create()->id]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('equipments', 2);
    }

    public function test_serial_can_be_null_for_multiple_equipments_and_relations_work(): void
    {
        $customer = Customer::factory()->create();
        $category = EquipmentCategory::factory()->create();
        $first = Equipment::factory()->create(['customer_id' => $customer->id, 'equipment_category_id' => $category->id]);
        Equipment::factory()->create(['customer_id' => $customer->id, 'equipment_category_id' => $category->id]);
        $this->assertNull($first->serial_number);
        $this->assertSame(2, $customer->equipments()->count());
        $this->assertSame(2, $category->equipments()->count());
        $this->assertSame($customer->id, $first->customer->id);
        $this->assertSame($category->id, $first->category->id);
    }

    public function test_admin_transfer_requires_confirmation_and_attendant_cannot_transfer(): void
    {
        $equipment = Equipment::factory()->create();
        $other = Customer::factory()->create();
        $data = $this->payload(['customer_id' => $other->id, 'equipment_category_id' => $equipment->equipment_category_id]);
        $this->actingAs($this->staff(UserRole::Attendant))->put(route('admin.equipments.update', $equipment), $data + ['transfer_confirmed' => 1])->assertSessionHasErrors('customer_id');
        $this->assertNotSame($other->id, $equipment->fresh()->customer_id);
        $this->actingAs($this->staff())->put(route('admin.equipments.update', $equipment), $data)->assertSessionHasErrors('customer_id');
        $this->put(route('admin.equipments.update', $equipment), $data + ['transfer_confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $equipment->fresh()->customer_id);
    }

    public function test_null_optional_fields_and_json_specs_for_different_categories(): void
    {
        $this->actingAs($this->staff())->post(route('admin.equipments.store'), $this->payload())->assertSessionHasNoErrors();
        $first = Equipment::first();
        foreach (['capacity', 'capacity_unit', 'power', 'screen_size', 'technical_specifications', 'purchase_date'] as $field) {
            $this->assertNull($first->getAttribute($field));
        }
        $this->post(route('admin.equipments.store'), $this->payload([
            'name' => 'Lavadora', 'capacity' => '12.5', 'capacity_unit' => 'kg', 'power' => '500',
            'technical_specifications' => [['name' => 'Tipo de abertura', 'value' => 'Frontal'], ['name' => '', 'value' => '']],
        ]))->assertSessionHasNoErrors();
        $washer = Equipment::latest('id')->first();
        $this->assertSame('12.500', $washer->capacity);
        $this->assertSame([['name' => 'Tipo de abertura', 'value' => 'Frontal']], $washer->technical_specifications);
        $this->post(route('admin.equipments.store'), $this->payload(['name' => 'Televisão', 'screen_size' => '55', 'technical_specifications' => [['name' => 'Tecnologia', 'value' => 'LED']]]))->assertSessionHasNoErrors();
        $screen = Equipment::latest('id')->first();
        $this->assertSame('55.00', $screen->screen_size);
        $this->assertNull($screen->capacity);
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_equipment_data_is_rejected(array $overrides, string $field): void
    {
        $this->actingAs($this->staff())->post(route('admin.equipments.store'), $this->payload($overrides))->assertSessionHasErrors($field);
        $this->assertDatabaseCount('equipments', 0);
    }

    public static function invalidFields(): array
    {
        return [
            [['name' => ''], 'name'], [['voltage' => '440v'], 'voltage'], [['capacity' => 12], 'capacity_unit'],
            [['capacity' => -1, 'capacity_unit' => 'kg'], 'capacity'], [['power' => '100.123'], 'power'],
            [['screen_size' => 0], 'screen_size'], [['purchase_date' => 'not-date'], 'purchase_date'],
            [['technical_specifications' => 'not-json-array'], 'technical_specifications'],
            [['technical_specifications' => [['name' => 'Tecnologia', 'value' => '']]], 'technical_specifications.0.value'],
            [['technical_specifications' => [['name' => 'X', 'value' => 'Y', 'unexpected' => 'z']]], 'technical_specifications.0'],
            [['customer_id' => [1], 'serial_number' => 'TEST'], 'customer_id'],
        ];
    }

    public function test_pagination_filters_search_and_eager_loading_work(): void
    {
        $customer = Customer::factory()->create();
        $category = EquipmentCategory::factory()->create();
        Equipment::factory()->count(17)->create(['customer_id' => $customer->id, 'equipment_category_id' => $category->id, 'created_at' => now()->subDay()]);
        $target = Equipment::factory()->create(['customer_id' => $customer->id, 'equipment_category_id' => $category->id, 'name' => 'Lavadora Aurora', 'brand' => 'Marca Aurora', 'model' => 'MODELO-X', 'serial_number' => 'SER-987', 'status' => 'inactive']);
        $this->actingAs($this->staff())->get(route('admin.equipments.index'))->assertOk()
            ->assertViewHas('equipments', fn ($rows) => $rows->total() === 18 && $rows->count() === 15 && $rows->first()->id === $target->id && $rows->every(fn ($row) => $row->relationLoaded('category') && $row->relationLoaded('customer')));
        $this->get(route('admin.equipments.index', ['page' => 2]))->assertViewHas('equipments', fn ($rows) => $rows->count() === 3);
        foreach (['Aurora', 'Marca Aurora', 'MODELO-X', 'SER-987'] as $search) {
            $this->get(route('admin.equipments.index', ['search' => $search]))->assertViewHas('equipments', fn ($rows) => $rows->total() === 1);
        }
        $this->get(route('admin.equipments.index', ['customer_id' => $customer->id, 'equipment_category_id' => $category->id, 'status' => 'inactive']))->assertViewHas('equipments', fn ($rows) => $rows->total() === 1);
        $this->get(route('admin.equipments.index', ['sort' => 'oldest']))->assertViewHas('equipments', fn ($rows) => $rows->first()->id !== $target->id);
        $this->get(route('admin.equipments.show', $target))->assertOk()->assertSee('Inativo');
    }

    public function test_customer_details_show_only_owned_equipments_and_prefill_create(): void
    {
        $customer = Customer::factory()->create();
        $owned = Equipment::factory()->create(['customer_id' => $customer->id, 'name' => 'Lavadora do cliente']);
        Equipment::factory()->create(['name' => 'Equipamento de outro cliente']);
        $this->actingAs($this->staff())->get(route('admin.customers.show', $customer))->assertOk()
            ->assertSee('Equipamentos cadastrados')->assertSee($owned->name)->assertDontSee('Equipamento de outro cliente')
            ->assertSee(route('admin.equipments.create', ['customer_id' => $customer->id]), false);
        $this->get(route('admin.equipments.create', ['customer_id' => $customer->id]))->assertOk()
            ->assertViewHas('selectedCustomer', fn ($selected) => $selected->id === $customer->id);
    }

    public function test_lookup_routes_are_bounded_authorized_and_searchable(): void
    {
        Customer::factory()->count(24)->create();
        $target = Customer::factory()->create(['name' => 'Cliente procurado', 'document' => '52998224725']);
        $active = EquipmentCategory::factory()->create(['name' => 'Categoria ativa']);
        EquipmentCategory::factory()->create(['name' => 'Categoria inativa', 'status' => 'inactive']);
        $this->actingAs($this->staff(UserRole::Attendant))->getJson(route('admin.equipment-options.customers'))->assertOk()->assertJsonCount(20, 'options');
        $this->getJson(route('admin.equipment-options.customers', ['search' => '529.982.247-25']))->assertOk()->assertJsonPath('options.0.id', $target->id);
        $this->getJson(route('admin.equipment-options.categories'))->assertOk()->assertJsonCount(1, 'options')->assertJsonPath('options.0.id', $active->id);
        $this->getJson(route('admin.equipment-options.categories', ['include_inactive' => 1]))->assertJsonCount(2, 'options');
        $this->actingAs($this->staff(UserRole::Technician))->getJson(route('admin.equipment-options.customers'))->assertForbidden();
    }

    public function test_category_admin_can_create_edit_and_inactivate_without_changing_equipment_links(): void
    {
        $this->actingAs($this->staff())->post(route('admin.equipment-categories.store'), ['name' => 'Máquina especial', 'icon' => 'tool', 'status' => 'active', 'capacity_unit' => 'kg'])->assertSessionHasNoErrors();
        $category = EquipmentCategory::sole();
        $equipment = Equipment::factory()->create(['equipment_category_id' => $category->id]);
        $this->put(route('admin.equipment-categories.update', $category), ['name' => 'Máquina especial', 'slug' => $category->slug, 'icon' => 'tool', 'status' => 'inactive', 'capacity_unit' => 'kg'])->assertSessionHasNoErrors();
        $this->assertSame(EquipmentStatus::Inactive, $category->fresh()->status);
        $this->assertSame($category->id, $equipment->fresh()->category->id);
    }

    public function test_duplicate_category_name_and_slug_are_rejected(): void
    {
        EquipmentCategory::factory()->create(['name' => 'Televisão', 'slug' => 'television']);
        $this->actingAs($this->staff())->post(route('admin.equipment-categories.store'), ['name' => 'Televisao', 'slug' => 'another-slug', 'icon' => 'box', 'status' => 'active'])->assertSessionHasErrors('name_key');
        $this->post(route('admin.equipment-categories.store'), ['name' => 'Outra categoria', 'slug' => 'television', 'icon' => 'box', 'status' => 'active'])->assertSessionHasErrors('slug');
        $this->assertDatabaseCount('equipment_categories', 1);
    }

    public function test_seeder_is_idempotent_and_preserves_administrator_edits(): void
    {
        $this->seed(EquipmentCategorySeeder::class);
        $this->assertDatabaseCount('equipment_categories', 31);
        $washer = EquipmentCategory::where('slug', 'washing-machine')->firstOrFail();
        $washer->update(['name' => 'Lavadora modificada', 'status' => 'inactive']);
        $this->seed(EquipmentCategorySeeder::class);
        $this->assertDatabaseCount('equipment_categories', 31);
        $this->assertSame('Lavadora modificada', $washer->fresh()->name);
        $this->assertSame(EquipmentStatus::Inactive, $washer->fresh()->status);
        foreach (['refrigerator', 'microwave', 'television', 'blender', 'air-conditioner', 'industrial-equipment'] as $slug) {
            $this->assertDatabaseHas('equipment_categories', ['slug' => $slug]);
        }
    }

    public function test_new_dynamic_category_works_without_code_changes(): void
    {
        $category = EquipmentCategory::factory()->create(['name' => 'Bomba hidráulica', 'capacity_unit' => 'other']);
        $this->actingAs($this->staff(UserRole::Attendant))->post(route('admin.equipments.store'), $this->payload([
            'equipment_category_id' => $category->id, 'name' => 'Bomba', 'technical_specifications' => [['name' => 'Vazão', 'value' => '10 m³/h']],
        ]))->assertSessionHasNoErrors();
        $this->assertSame('10 m³/h', Equipment::sole()->technical_specifications[0]['value']);
    }

    public function test_delete_endpoints_do_not_exist_and_foreign_keys_preserve_records(): void
    {
        $equipment = Equipment::factory()->create();
        $this->actingAs($this->staff())->delete(route('admin.equipments.show', $equipment))->assertStatus(405);
        $this->delete('/admin/equipment-categories/'.$equipment->equipment_category_id)->assertStatus(405);
        $this->assertDatabaseCount('equipments', 1);
        $this->expectException(QueryException::class);
        DB::table('equipment_categories')->where('id', $equipment->equipment_category_id)->delete();
    }

    public function test_csrf_is_required_for_equipment_writes(): void
    {
        $data = $this->payload();
        $this->actingAs($this->staff());
        $this->app->instance('env', 'local');
        try {
            $this->post(route('admin.equipments.store'), $data)->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertDatabaseCount('equipments', 0);
    }

    public function test_zero_specification_value_is_preserved_and_errors_render_after_invalid_input(): void
    {
        $this->actingAs($this->staff())->post(route('admin.equipments.store'), $this->payload([
            'technical_specifications' => [['name' => 'Contador inicial', 'value' => '0']],
        ]))->assertSessionHasNoErrors();
        $this->assertSame('0', Equipment::sole()->technical_specifications[0]['value']);
        $this->get(route('admin.equipments.show', Equipment::sole()))->assertOk()->assertSee('Contador inicial')->assertSee('>0</dd>', false);
        $this->from(route('admin.equipments.create'))->post(route('admin.equipments.store'), $this->payload([
            'customer_id' => [1], 'name' => ['invalid'],
        ]))->assertSessionHasErrors(['customer_id', 'name']);
        $response = $this->withCookie(config('session.cookie'), session()->getId())->get(route('admin.equipments.create'));
        $response->assertOk()->assertSee('Não foi possível salvar.');
    }

    public function test_server_rendered_option_search_works_without_javascript(): void
    {
        EquipmentCategory::factory()->count(21)->create();
        $category = EquipmentCategory::factory()->create(['name' => 'Z Categoria procurada']);
        $customer = Customer::factory()->create(['name' => 'Cliente procurado']);
        $this->actingAs($this->staff())->get(route('admin.equipments.create', [
            'customer_search' => 'Cliente procurado', 'category_search' => 'Z Categoria procurada', 'customer_id' => $customer->id,
        ]))->assertOk()->assertViewHas('categories', fn ($rows) => $rows->count() === 1 && $rows->first()->id === $category->id)
            ->assertViewHas('selectedCustomer', fn ($selected) => $selected->id === $customer->id);
    }
}
