<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Os testes exigem SQLite em memória. Nenhuma migration foi executada.');
        }
    }

    private function staff(UserRole $role = UserRole::Admin): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function data(array $overrides = []): array
    {
        return array_replace([
            'type' => 'individual', 'name' => 'Cliente de Teste', 'document' => '529.982.247-25',
            'email' => 'comercial@example.test', 'phone' => '(11) 91234-5678', 'status' => 'active',
            'whatsapp' => '(11) 99876-5432', 'zip_code' => '01001-000',
            'address' => 'Praça de Teste', 'address_number' => '10', 'city' => 'São Paulo', 'state' => 'sp',
        ], $overrides);
    }

    #[DataProvider('permissions')]
    public function test_profile_permissions_are_enforced_on_every_route(string $role, bool $canRead, bool $canWrite): void
    {
        $customer = Customer::factory()->create();
        $this->actingAs($this->staff(UserRole::from($role)));
        $this->get(route('admin.customers.index'))->assertStatus($canRead ? 200 : 403);
        $this->get(route('admin.customers.show', $customer))->assertStatus($canRead ? 200 : 403);
        $this->get(route('admin.customers.create'))->assertStatus($canWrite ? 200 : 403);
        $this->get(route('admin.customers.edit', $customer))->assertStatus($canWrite ? 200 : 403);
        if (! $canWrite) {
            $this->post(route('admin.customers.store'), $this->data())->assertForbidden();
            $this->put(route('admin.customers.update', $customer), $this->data())->assertForbidden();
            $this->assertDatabaseCount('customers', 1);
        }
    }

    public static function permissions(): array
    {
        return [
            ['admin', true, true], ['attendant', true, true],
            ['finance', true, false], ['viewer', true, false],
            ['technician', false, false], ['customer', false, false],
        ];
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.customers.index'))->assertRedirect(route('login'));
        $this->post(route('admin.customers.store'), $this->data())->assertRedirect(route('login'));
    }

    public function test_attendant_can_create_customer_without_an_access_account(): void
    {
        $this->actingAs($this->staff(UserRole::Attendant));
        $this->post(route('admin.customers.store'), $this->data())->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.customers.show', Customer::sole()))->assertSessionHas('status');
        $customer = Customer::sole();
        $this->assertNull($customer->user_id);
        $this->assertSame('52998224725', $customer->document);
        $this->assertSame('11912345678', $customer->phone);
        $this->assertSame('11998765432', $customer->whatsapp);
        $this->assertSame('01001000', $customer->zip_code);
        $this->assertSame('SP', $customer->state);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_optional_fields_accept_null_and_type_and_status_are_cast(): void
    {
        $this->actingAs($this->staff())->post(route('admin.customers.store'), [
            'type' => 'company', 'name' => 'Empresa Teste', 'document' => '11.222.333/0001-81', 'status' => 'inactive',
        ])->assertSessionHasNoErrors();
        $customer = Customer::sole();
        $this->assertSame(CustomerType::Company, $customer->type);
        $this->assertSame(CustomerStatus::Inactive, $customer->status);
        $this->assertNull($customer->email);
        $this->assertNull($customer->phone);
        $this->assertNull($customer->address);
    }

    public function test_attendant_updates_commercial_data_without_changing_authentication_or_role(): void
    {
        $user = User::factory()->create(['role' => UserRole::Customer, 'document' => '52998224725']);
        $customer = Customer::factory()->create(['user_id' => $user->id, 'document' => $user->document]);
        $original = $user->fresh()->getRawOriginal();
        $this->actingAs($this->staff(UserRole::Attendant))
            ->put(route('admin.customers.update', $customer), $this->data(['name' => 'Nome comercial atualizado']))
            ->assertRedirect(route('admin.customers.show', $customer))->assertSessionHasNoErrors();
        $this->assertSame('Nome comercial atualizado', $customer->fresh()->name);
        $this->assertSame($user->id, $customer->fresh()->user_id);
        $this->assertSame($original, $user->fresh()->getRawOriginal());
    }

    public function test_user_link_and_role_cannot_be_changed_even_by_admin_form(): void
    {
        $customer = Customer::factory()->create();
        $otherUser = User::factory()->create(['role' => UserRole::Customer]);
        $this->actingAs($this->staff())->put(route('admin.customers.update', $customer),
            $this->data(['user_id' => $otherUser->id, 'role' => 'admin']))
            ->assertSessionHasErrors(['user_id', 'role']);
        $this->assertNull($customer->fresh()->user_id);
        $this->assertSame(UserRole::Customer, $otherUser->fresh()->role);
    }

    #[DataProvider('invalidData')]
    public function test_invalid_data_is_rejected(array $overrides, string $field): void
    {
        $this->actingAs($this->staff())->post(route('admin.customers.store'), $this->data($overrides))
            ->assertSessionHasErrors($field);
        $this->assertDatabaseCount('customers', 0);
        if (in_array($field, ['type', 'status'], true)) {
            $this->assertStringContainsString('Selecione uma opção válida', session('errors')->first($field));
        }
    }

    public static function invalidData(): array
    {
        return [
            [['document' => '11111111111'], 'document'],
            [['type' => 'company', 'document' => '11222333000180'], 'document'],
            [['type' => 'company', 'document' => '52998224725'], 'document'],
            [['email' => 'invalid'], 'email'],
            [['phone' => '123'], 'phone'],
            [['whatsapp' => '123'], 'whatsapp'],
            [['zip_code' => '123'], 'zip_code'],
            [['state' => 'XX'], 'state'],
            [['type' => 'unknown'], 'type'],
            [['status' => 'unknown'], 'status'],
        ];
    }

    public function test_document_is_unique_even_when_an_existing_customer_is_inactive(): void
    {
        Customer::factory()->create(['document' => '52998224725', 'status' => 'inactive']);
        $this->actingAs($this->staff())->post(route('admin.customers.store'), $this->data())
            ->assertSessionHasErrors('document');
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_update_can_keep_own_document_but_cannot_take_another_customers_document(): void
    {
        $customer = Customer::factory()->create(['document' => '52998224725']);
        $this->actingAs($this->staff())->put(route('admin.customers.update', $customer), $this->data())
            ->assertSessionHasNoErrors();
        Customer::factory()->create(['document' => '11222333000181', 'type' => 'company']);
        $this->put(route('admin.customers.update', $customer), $this->data(['document' => '11222333000181', 'type' => 'company']))
            ->assertSessionHasErrors('document');
        $this->assertSame('52998224725', $customer->fresh()->document);
    }

    public function test_public_registration_creates_one_user_and_one_linked_customer(): void
    {
        $this->post(route('register.store'), $this->data([
            'password' => 'Secure@Test1234', 'password_confirmation' => 'Secure@Test1234',
            'role' => 'admin', 'user_id' => 999, 'status' => 'inactive', 'notes' => 'injected',
        ]))->assertRedirect(route('portal.dashboard'))->assertSessionHasNoErrors();
        $user = User::sole();
        $customer = Customer::sole();
        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertSame($user->id, $customer->user_id);
        $this->assertSame($customer->id, $user->customer->id);
        $this->assertSame($user->id, $customer->user->id);
        $this->assertSame(CustomerStatus::Active, $customer->status);
        $this->assertNull($customer->notes);
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'));
        $this->post(route('register.store'), $this->data(['password' => 'Secure@Test1234', 'password_confirmation' => 'Secure@Test1234']))
            ->assertSessionHasErrors(['email', 'document'], errorBag: 'register');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_public_registration_does_not_claim_existing_unlinked_customer_by_document_or_email(): void
    {
        $customer = Customer::factory()->create(['document' => '52998224725', 'email' => 'existing@example.test']);
        $this->post(route('register.store'), $this->data(['password' => 'Secure@Test1234', 'password_confirmation' => 'Secure@Test1234']))
            ->assertSessionHasErrors('document', errorBag: 'register');
        $this->post(route('register.store'), $this->data([
            'document' => '11222333000181', 'email' => $customer->email,
            'password' => 'Secure@Test1234', 'password_confirmation' => 'Secure@Test1234',
        ]))->assertSessionHasErrors('email', errorBag: 'register');
        $this->assertNull($customer->fresh()->user_id);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_registration_rolls_back_user_if_customer_creation_fails(): void
    {
        Event::listen('eloquent.creating: '.Customer::class, function () {
            throw new \RuntimeException('Isolated transaction test');
        });
        try {
            $this->post(route('register.store'), $this->data(['password' => 'Secure@Test1234', 'password_confirmation' => 'Secure@Test1234']))
                ->assertStatus(500);
        } finally {
            Event::forget('eloquent.creating: '.Customer::class);
        }
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_database_prevents_two_customers_sharing_the_same_user(): void
    {
        $user = User::factory()->create();
        Customer::factory()->create(['user_id' => $user->id]);
        $this->expectException(UniqueConstraintViolationException::class);
        Customer::factory()->create(['user_id' => $user->id]);
    }

    public function test_pagination_and_date_ordering_work_without_loading_all_records(): void
    {
        Customer::factory()->count(17)->create(['created_at' => now()->subDay()]);
        $newest = Customer::factory()->create(['name' => 'Mais recente']);
        $this->actingAs($this->staff())->get(route('admin.customers.index'))
            ->assertOk()->assertViewHas('customers', fn ($rows) => $rows->total() === 18 && $rows->count() === 15 && $rows->first()->id === $newest->id);
        $this->get(route('admin.customers.index', ['page' => 2]))->assertViewHas('customers', fn ($rows) => $rows->count() === 3);
        $this->get(route('admin.customers.index', ['sort' => 'oldest']))->assertViewHas('customers', fn ($rows) => $rows->first()->id !== $newest->id);
    }

    public function test_search_supports_name_document_email_and_formatted_phone(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Oficina Aurora', 'document' => '52998224725',
            'email' => 'aurora@example.test', 'phone' => '11912345678',
        ]);
        Customer::factory()->create(['name' => 'Outro cadastro', 'phone' => '21987654321']);
        $this->actingAs($this->staff());
        foreach (['Aurora', '529.982.247-25', 'aurora@example.test', '(11) 91234-5678'] as $search) {
            $this->get(route('admin.customers.index', ['search' => $search]))->assertOk()
                ->assertViewHas('customers', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $customer->id);
        }
        $this->get(route('admin.customers.index', ['search' => '%']))->assertViewHas('customers', fn ($rows) => $rows->total() === 0);
    }

    public function test_filters_and_empty_state_are_supported(): void
    {
        Customer::factory()->create(['type' => 'company', 'status' => 'inactive']);
        Customer::factory()->create(['type' => 'individual', 'status' => 'active']);
        $this->actingAs($this->staff())->get(route('admin.customers.index', ['type' => 'company', 'status' => 'inactive']))
            ->assertViewHas('customers', fn ($rows) => $rows->total() === 1);
        $this->get(route('admin.customers.index', ['search' => 'not-found']))
            ->assertOk()->assertSee('Nenhum cliente encontrado');
    }

    public function test_readonly_profiles_do_not_see_write_actions_or_navigation_when_denied(): void
    {
        $this->actingAs($this->staff(UserRole::Finance))->get(route('admin.customers.index'))
            ->assertOk()->assertDontSee('Cadastrar cliente');
        $this->actingAs($this->staff(UserRole::Technician))->get(route('admin.dashboard'))
            ->assertOk()->assertDontSee('Gerenciar clientes')->assertDontSee('href="'.route('admin.customers.index').'"', false);
    }

    public function test_existing_customer_accounts_are_imported_without_modifying_users_and_backfill_is_idempotent(): void
    {
        $user = User::factory()->create(['role' => UserRole::Customer, 'document' => '52998224725', 'phone' => '11912345678']);
        $legacy = User::factory()->create(['role' => UserRole::Customer, 'document' => null]);
        $admin = $this->staff();
        $original = $user->fresh()->getRawOriginal();
        $migration = require database_path('migrations/2026_12_08_000003_backfill_customers_from_existing_accounts.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseCount('customers', 2);
        $this->assertSame($original, $user->fresh()->getRawOriginal());
        $this->assertSame('52998224725', $user->fresh()->customer->document);
        $this->assertNull($legacy->fresh()->customer->document);
        $this->assertNull($admin->fresh()->customer);
    }

    public function test_no_delete_endpoint_exists_and_notes_are_escaped(): void
    {
        $customer = Customer::factory()->create(['notes' => '<script>alert(1)</script>']);
        $this->actingAs($this->staff())->get(route('admin.customers.show', $customer))
            ->assertOk()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->delete(route('admin.customers.show', $customer))->assertStatus(405);
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_customer_cannot_read_or_modify_another_customer_through_admin_routes(): void
    {
        $account = User::factory()->create(['role' => UserRole::Customer]);
        $otherCustomer = Customer::factory()->create();
        $this->actingAs($account)->get(route('admin.customers.show', $otherCustomer))->assertForbidden();
        $this->put(route('admin.customers.update', $otherCustomer), $this->data())->assertForbidden();
    }
}
