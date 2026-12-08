<?php

namespace Tests\Feature;

use App\Enums\EquipmentOwnershipEvent;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\EquipmentOwnershipHistory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EquipmentOwnershipHistoryTest extends TestCase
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

    private function payload(Equipment $equipment, array $overrides = []): array
    {
        return array_replace([
            'customer_id' => $equipment->customer_id,
            'equipment_category_id' => $equipment->equipment_category_id,
            'name' => $equipment->name,
            'status' => $equipment->status->value,
        ], $overrides);
    }

    public function test_new_equipment_records_its_initial_owner_atomically(): void
    {
        $admin = $this->actor();
        $customer = Customer::factory()->create();
        $category = EquipmentCategory::factory()->create();
        $this->actingAs($admin)->post(route('admin.equipments.store'), [
            'customer_id' => $customer->id, 'equipment_category_id' => $category->id,
            'name' => 'Televisão da sala', 'status' => 'active',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $history = EquipmentOwnershipHistory::sole();
        $this->assertSame(EquipmentOwnershipEvent::InitialRegistration, $history->event_type);
        $this->assertNull($history->previousCustomer);
        $this->assertSame($customer->id, $history->newCustomer->id);
        $this->assertSame($admin->id, $history->transferredBy->id);
        $this->assertSame(Equipment::sole()->id, $history->equipment->id);
        $this->assertCount(1, $history->equipment->ownershipHistories);
    }

    public function test_backfill_uses_reference_dates_and_is_idempotent(): void
    {
        $equipment = Equipment::factory()->create(['created_at' => '2024-01-02 10:30:00']);
        $migration = require database_path('migrations/2026_12_08_000007_backfill_equipment_ownership_histories.php');
        $migration->up();
        $migration->up();
        $history = EquipmentOwnershipHistory::sole();
        $this->assertSame($equipment->customer_id, $history->new_customer_id);
        $this->assertNull($history->previous_customer_id);
        $this->assertNull($history->transferred_by);
        $this->assertSame('2024-01-02 10:30:00', $history->created_at->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('não comprova aquisição ou transferência real', $history->notes);
        $migration->down();
        $this->assertDatabaseCount('equipment_ownership_histories', 1);
    }

    public function test_attendant_can_register_an_initial_owner_without_being_recorded_as_admin(): void
    {
        $equipment = Equipment::factory()->make();
        $this->actingAs($this->actor(UserRole::Attendant))->post(route('admin.equipments.store'), $this->payload($equipment))->assertSessionHasNoErrors();
        $history = EquipmentOwnershipHistory::sole();
        $this->assertNull($history->transferred_by);
        $this->assertSame(EquipmentOwnershipEvent::InitialRegistration, $history->event_type);
    }

    public function test_timeline_has_an_empty_state_for_missing_records(): void
    {
        $equipment = Equipment::factory()->create();
        $this->actingAs($this->actor())->get(route('admin.equipments.show', $equipment))->assertOk()->assertSee('Nenhum registro de proprietário disponível.');
    }

    public function test_transfer_preserves_identity_and_previous_owner_and_records_admin_and_notes(): void
    {
        $equipment = Equipment::factory()->create(['serial_number' => 'TV-100', 'description' => 'Descrição preservada']);
        $previousCustomer = $equipment->customer;
        $newCustomer = Customer::factory()->create();
        $admin = $this->actor();
        $this->actingAs($admin)->put(route('admin.equipments.update', $equipment), $this->payload($equipment, [
            'customer_id' => $newCustomer->id, 'transfer_confirmed' => 1, 'transfer_notes' => 'Transferência autorizada.',
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $equipment->refresh();
        $this->assertDatabaseCount('equipments', 1);
        $this->assertSame($newCustomer->id, $equipment->customer_id);
        $this->assertSame('TV-100', $equipment->serial_number);
        $this->assertSame('Descrição preservada', $equipment->description);
        $history = EquipmentOwnershipHistory::sole();
        $this->assertSame($equipment->id, $history->equipment_id);
        $this->assertSame($previousCustomer->id, $history->previousCustomer->id);
        $this->assertSame($newCustomer->id, $history->newCustomer->id);
        $this->assertSame($admin->id, $history->transferredBy->id);
        $this->assertSame(EquipmentOwnershipEvent::Transfer, $history->event_type);
        $this->assertSame('Transferência autorizada.', $history->notes);
    }

    public function test_missing_confirmation_and_attendant_transfer_are_rejected_without_history(): void
    {
        $equipment = Equipment::factory()->create();
        $originalOwner = $equipment->customer_id;
        $data = $this->payload($equipment, ['customer_id' => Customer::factory()->create()->id]);
        $this->actingAs($this->actor())->put(route('admin.equipments.update', $equipment), $data)->assertSessionHasErrors('customer_id');
        $this->actingAs($this->actor(UserRole::Attendant))->put(route('admin.equipments.update', $equipment), $data + ['transfer_confirmed' => 1])->assertSessionHasErrors('customer_id');
        $this->assertSame($originalOwner, $equipment->fresh()->customer_id);
        $this->assertDatabaseCount('equipment_ownership_histories', 0);
    }

    public function test_confirmed_transfer_to_same_owner_is_rejected_but_normal_edit_is_allowed(): void
    {
        $equipment = Equipment::factory()->create();
        $this->actingAs($this->actor())->put(route('admin.equipments.update', $equipment), $this->payload($equipment, ['transfer_confirmed' => 1]))->assertSessionHasErrors('customer_id');
        $this->put(route('admin.equipments.update', $equipment), $this->payload($equipment, ['name' => 'Nome atualizado']))->assertSessionHasNoErrors();
        $this->assertSame('Nome atualizado', $equipment->fresh()->name);
        $this->assertDatabaseCount('equipment_ownership_histories', 0);
    }

    public function test_history_failure_rolls_back_both_creation_and_transfer(): void
    {
        $equipment = Equipment::factory()->create();
        $originalOwner = $equipment->customer_id;
        // Real database failures exercise rollback without touching the main database.
        DB::unprepared("CREATE TRIGGER reject_ownership_history BEFORE INSERT ON equipment_ownership_histories BEGIN SELECT RAISE(ABORT, 'history unavailable'); END");
        $this->withoutExceptionHandling()->actingAs($this->actor());
        try {
            $this->put(route('admin.equipments.update', $equipment), $this->payload($equipment, [
                'customer_id' => Customer::factory()->create()->id, 'transfer_confirmed' => 1,
            ]));
            $this->fail('A falha de gravação deveria interromper a transferência.');
        } catch (QueryException) {
            $this->assertSame($originalOwner, $equipment->fresh()->customer_id);
            $this->assertDatabaseCount('equipment_ownership_histories', 0);
        }
        try {
            $this->post(route('admin.equipments.store'), $this->payload($equipment));
            $this->fail('A falha de gravação deveria interromper o cadastro.');
        } catch (QueryException) {
            $this->assertDatabaseCount('equipments', 1);
        } finally {
            DB::unprepared('DROP TRIGGER reject_ownership_history');
        }
    }

    public function test_equipment_update_failure_rolls_back_the_already_inserted_history(): void
    {
        $equipment = Equipment::factory()->create();
        $originalOwner = $equipment->customer_id;
        DB::unprepared("CREATE TRIGGER reject_equipment_update BEFORE UPDATE ON equipments BEGIN SELECT RAISE(ABORT, 'equipment unavailable'); END");
        $this->withoutExceptionHandling()->actingAs($this->actor());
        try {
            $this->put(route('admin.equipments.update', $equipment), $this->payload($equipment, [
                'customer_id' => Customer::factory()->create()->id, 'transfer_confirmed' => 1,
            ]));
            $this->fail('A falha de atualização deveria desfazer o histórico.');
        } catch (QueryException) {
            $this->assertSame($originalOwner, $equipment->fresh()->customer_id);
            $this->assertDatabaseCount('equipment_ownership_histories', 0);
        } finally {
            DB::unprepared('DROP TRIGGER reject_equipment_update');
        }
    }

    public function test_timeline_is_ordered_paginated_and_not_accessible_to_customers_or_technicians(): void
    {
        $equipment = Equipment::factory()->create();
        $migration = require database_path('migrations/2026_12_08_000007_backfill_equipment_ownership_histories.php');
        $migration->up();
        $admin = $this->actor();
        $this->actingAs($admin);
        foreach (range(1, 16) as $i) {
            $this->put(route('admin.equipments.update', $equipment), $this->payload($equipment->refresh(), [
                'customer_id' => Customer::factory()->create()->id, 'transfer_confirmed' => 1,
                'transfer_notes' => $i === 16 ? '<script>última transferência</script>' : 'Transferência '.$i,
            ]))->assertSessionHasNoErrors();
        }
        $response = $this->get(route('admin.equipments.show', $equipment))->assertOk()
            ->assertSee('Histórico de proprietários')->assertSee($admin->name)
            ->assertSee('&lt;script&gt;última transferência&lt;/script&gt;', false)
            ->assertDontSee('<script>última transferência</script>', false);
        $histories = $response->viewData('ownershipHistories');
        $this->assertSame(17, $histories->total());
        $this->assertCount(15, $histories);
        $this->assertSame(EquipmentOwnershipHistory::max('id'), $histories->first()->id);
        $this->assertTrue($histories->first()->relationLoaded('previousCustomer'));
        $this->assertTrue($histories->first()->relationLoaded('newCustomer'));
        $this->assertTrue($histories->first()->relationLoaded('transferredBy'));
        $this->get(route('admin.equipments.show', [$equipment, 'ownership_page' => 2]))->assertOk()->assertSee('Registro inicial')->assertSee('não comprova aquisição');
        foreach ([UserRole::Customer, UserRole::Technician] as $role) {
            $this->actingAs($this->actor($role))->get(route('admin.equipments.show', $equipment))->assertForbidden();
        }
    }

    public function test_history_foreign_keys_protect_equipment_customers_and_actor(): void
    {
        $equipment = Equipment::factory()->create();
        $oldCustomer = $equipment->customer;
        $admin = $this->actor();
        $this->actingAs($admin)->put(route('admin.equipments.update', $equipment), $this->payload($equipment, [
            'customer_id' => Customer::factory()->create()->id, 'transfer_confirmed' => 1,
        ]))->assertSessionHasNoErrors();
        foreach ([$equipment->fresh(), $oldCustomer, $equipment->fresh()->customer, $admin] as $model) {
            try {
                $model->delete();
                $this->fail('O registro vinculado ao histórico não deveria ser excluído.');
            } catch (QueryException) {
                $this->assertDatabaseHas($model->getTable(), ['id' => $model->id]);
            }
        }
        $this->assertDatabaseCount('equipment_ownership_histories', 1);
    }
}
