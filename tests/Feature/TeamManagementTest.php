<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Equipment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ServiceOrder;
use App\Models\TeamHistory;
use App\Models\TechnicalSpecialty;
use App\Models\User;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Team\TeamAssignments;
use App\Services\Team\TeamService;
use App\Support\TeamQueries;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TeamManagementTest extends TestCase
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

    private function data(?User $user = null, array $extra = []): array
    {
        return ['name' => $user?->name ?? 'Funcionário de teste', 'email' => $user?->email ?? Str::random(12).'@example.test',
            'role' => $user?->role->value ?? 'attendant', 'is_active' => true, 'employee_code' => $user?->employee?->employee_code ?? 'EMP-'.strtoupper(Str::random(8)),
            'status' => 'active', 'job_title' => 'Assistente', 'department' => 'Operação', 'hire_date' => '2026-01-01', 'confirmed' => true, 'reason' => 'Alteração profissional autorizada', ...$extra];
    }

    private function tech(array $extra = []): User
    {
        $specialty = TechnicalSpecialty::create(['name' => 'Eletrônica '.Str::random(5), 'is_active' => true]);

        return app(TeamService::class)->save($this->admin, $this->data(extra: ['role' => 'technician', 'specialty_ids' => [$specialty->id], 'is_available' => true, ...$extra]));
    }

    private function order(?User $technician = null, string $state = 'open'): ServiceOrder
    {
        $equipment = Equipment::factory()->create();
        $order = app(OrderWorkflow::class)->open($this->admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Falha', 'service_type' => 'repair', 'priority' => 'normal', 'assigned_technician_id' => $technician?->id]);
        if ($state !== 'open') {
            DB::table('service_orders')->where('id', $order->id)->update(['status' => $state]);
        }

        return $order->refresh();
    }

    private function assignment(ServiceOrder $order, ?User $tech, array $extra = []): array
    {
        return ['assigned_technician_id' => $tech?->id, 'notes' => 'Redistribuição operacional autorizada', 'assignment_version' => $order->fresh()->assignment_version, ...$extra];
    }

    private function invalid(callable $call): void
    {
        try {
            $call();
            $this->fail('Esperava validação de equipe.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_create_and_edit_employee_keep_identity_on_user_and_audit_changes(): void
    {
        $data = $this->data(extra: ['phone' => '11999999999', 'notes' => 'NOTA PRIVADA']);
        $this->post(route('admin.team.employees.store'), $data)->assertRedirect();
        $user = User::where('email', strtolower($data['email']))->sole();
        $this->assertSame('attendant', $user->role->value);
        $this->assertNotNull($user->employee);
        $this->assertFalse(array_key_exists('name', $user->employee->getAttributes()));
        $this->assertSame('11999999999', $user->phone);
        $this->assertSame(1, TeamHistory::where('user_id', $user->id)->count());
        $this->put(route('admin.team.users.update', $user), $this->data($user, ['job_title' => 'Supervisor']))->assertRedirect();
        $this->assertSame('Supervisor', $user->employee->refresh()->job_title);
        $this->assertSame(2, TeamHistory::where('user_id', $user->id)->count());
        $this->assertArrayNotHasKey('password', TeamHistory::where('user_id', $user->id)->first()->snapshot);
        $this->delete(route('admin.team.users.update', $user))->assertMethodNotAllowed();
    }

    public function test_employee_code_email_roles_and_confirmation_are_validated(): void
    {
        $other = User::factory()->create(['role' => 'finance']);
        $this->postJson(route('admin.team.employees.store'), $this->data(extra: ['employee_code' => $other->employee->employee_code]))->assertUnprocessable();
        $this->postJson(route('admin.team.employees.store'), $this->data(extra: ['email' => $other->email]))->assertUnprocessable();
        $this->postJson(route('admin.team.employees.store'), $this->data(extra: ['role' => 'customer']))->assertUnprocessable();
        $this->postJson(route('admin.team.employees.store'), $this->data(extra: ['confirmed' => false]))->assertUnprocessable();
        $this->assertSame(2, User::count());
    }

    public function test_customer_accounts_cannot_be_converted_or_edited_by_team(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->putJson(route('admin.team.users.update', $customer), $this->data($customer, ['role' => 'admin']))->assertUnprocessable();
        $this->get(route('admin.team.users.edit', $customer))->assertForbidden();
        $this->assertSame('customer', $customer->refresh()->role->value);
        $this->assertNull($customer->employee);
    }

    public function test_own_role_and_last_active_admin_are_protected(): void
    {
        $this->putJson(route('admin.team.users.update', $this->admin), $this->data($this->admin, ['role' => 'finance']))->assertUnprocessable();
        $this->putJson(route('admin.team.users.update', $this->admin), $this->data($this->admin, ['is_active' => false]))->assertUnprocessable();
        $this->putJson(route('admin.team.users.update', $this->admin), $this->data($this->admin, ['status' => 'suspended']))->assertUnprocessable();
        $this->assertTrue($this->admin->refresh()->is_active);
        $this->assertSame('active', $this->admin->employee->status);
        $other = User::factory()->create(['role' => 'admin']);
        $this->put(route('admin.team.users.update', $other), $this->data($other, ['is_active' => false]))->assertRedirect();
        $this->assertFalse($other->refresh()->is_active);
        $this->assertSame(2, $other->access_version);
    }

    public static function inactiveStates(): array
    {
        return [[false, 'active'], [true, 'inactive'], [true, 'suspended']];
    }

    #[DataProvider('inactiveStates')]
    public function test_inactive_or_suspended_staff_cannot_log_in(bool $active, string $status): void
    {
        $user = User::factory()->create(['role' => 'attendant', 'password' => Hash::make('Secure@Test1234'), 'is_active' => $active]);
        $user->employee->update(['status' => $status]);
        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Secure@Test1234'])->assertSessionHasErrors('email', errorBag: 'login');
        $this->assertGuest();
    }

    public function test_deactivation_and_reactivation_do_not_restore_stale_sessions(): void
    {
        $user = User::factory()->create(['role' => 'attendant']);
        $version = $user->access_version;
        app(TeamService::class)->save($this->admin, $this->data($user, ['is_active' => false]), $user);
        $this->actingAs($user)->withSession(['access_version' => $version])->getJson(route('admin.dashboard'))->assertUnauthorized();
        app(TeamService::class)->save($this->admin, $this->data($user->refresh(), ['is_active' => true]), $user);
        $this->actingAs($user->refresh())->withSession(['access_version' => $version])->getJson(route('admin.dashboard'))->assertUnauthorized();
        $this->assertSame(3, $user->refresh()->access_version);
    }

    public function test_role_changes_revoke_old_sessions_and_prevent_self_promotion(): void
    {
        $user = User::factory()->create(['role' => 'attendant']);
        $this->actingAs($user)->putJson(route('admin.team.users.update', $user), $this->data($user, ['role' => 'admin']))->assertForbidden();
        app(TeamService::class)->save($this->admin, $this->data($user, ['role' => 'viewer']), $user);
        $this->actingAs($user->refresh())->withSession(['access_version' => 1])->getJson(route('admin.dashboard'))->assertUnauthorized();
        $this->assertSame('viewer', $user->refresh()->role->value);
    }

    public function test_technician_requires_valid_active_specialties_and_preserves_inactive_history(): void
    {
        $this->postJson(route('admin.team.employees.store'), $this->data(extra: ['role' => 'technician', 'is_available' => true]))->assertUnprocessable();
        $s = TechnicalSpecialty::create(['name' => 'Refrigeração', 'is_active' => false]);
        $this->postJson(route('admin.team.employees.store'), $this->data(extra: ['role' => 'technician', 'is_available' => true, 'specialty_ids' => [$s->id]]))->assertUnprocessable();
        $tech = $this->tech(['service_capacity' => 5]);
        $profile = $tech->employee->technicianProfile;
        $this->assertSame(5, $profile->service_capacity);
        $this->assertSame(1, $profile->specialties()->count());
        $profile->specialties->first()->update(['is_active' => false]);
        $this->get(route('admin.team.employees.show', $tech->employee))->assertOk()->assertSee($profile->specialties->first()->name);
    }

    public function test_assignment_transfer_and_removal_close_intervals_and_preserve_order_data(): void
    {
        $one = $this->tech();
        $two = $this->tech();
        $o = $this->order();
        $s = app(TeamAssignments::class);
        $original = $o->only(['customer_id', 'equipment_id', 'reported_problem', 'status']);
        $s->assign($o, $this->admin, $this->assignment($o, $one));
        $old = $o->assignments()->sole();
        $this->assertNull($old->ended_at);
        $s->assign($o, $this->admin, $this->assignment($o, $two));
        $this->assertNotNull($old->refresh()->ended_at);
        $this->assertNull($old->active_service_order_id);
        $s->assign($o, $this->admin, $this->assignment($o, null));
        $this->assertNull($o->refresh()->assigned_technician_id);
        $this->assertSame(3, $o->assignment_version);
        $this->assertSame($original, $o->only(['customer_id', 'equipment_id', 'reported_problem', 'status']));
        $this->assertSame(3, $o->assignments()->count());
        $this->assertSame(3, $o->statusHistories()->where('event_type', 'assigned')->count());
    }

    public function test_initial_assignment_is_audited_and_unavailable_technician_keeps_old_access(): void
    {
        $tech = $this->tech();
        $o = $this->order($tech);
        $this->assertSame(1, $o->assignments()->count());
        $invalid = $o->assignments()->sole()->getAttributes();
        unset($invalid['id']);
        $invalid['active_service_order_id'] = null;
        try {
            DB::table('service_order_assignments')->insert($invalid);
            $this->fail('Chave ativa nula deveria ser rejeitada.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $tech->employee->technicianProfile->update(['is_available' => false]);
        $this->actingAs($tech)->get(route('admin.service-orders.show', $o))->assertOk();
        $this->getJson(route('admin.team.workload'))->assertForbidden();
    }

    public function test_inactive_and_non_technician_targets_are_blocked(): void
    {
        $s = app(TeamAssignments::class);
        $o = $this->order();
        $tech = $this->tech();
        $tech->forceFill(['is_active' => false])->save();
        $this->invalid(fn () => $s->assign($o, $this->admin, $this->assignment($o, $tech)));
        $tech->forceFill(['is_active' => true])->save();
        $tech->employee->update(['status' => 'suspended']);
        $this->invalid(fn () => $s->assign($o, $this->admin, $this->assignment($o, $tech)));
        $finance = User::factory()->create(['role' => 'finance']);
        $this->invalid(fn () => $s->assign($o, $this->admin, $this->assignment($o, $finance)));
        $this->assertNull($o->refresh()->assigned_technician_id);
    }

    public function test_unavailability_override_requires_admin_confirmation_and_own_reason(): void
    {
        $tech = $this->tech(['is_available' => false]);
        $o = $this->order();
        $s = app(TeamAssignments::class);
        $this->invalid(fn () => $s->assign($o, $this->admin, $this->assignment($o, $tech)));
        $this->invalid(fn () => $s->assign($o, $this->admin, $this->assignment($o, $tech, ['availability_override' => true])));
        $attendant = User::factory()->create(['role' => 'attendant']);
        $this->invalid(fn () => $s->assign($o, $attendant, $this->assignment($o, $tech, ['availability_override' => true, 'override_reason' => 'Urgência autorizada'])));
        $s->assign($o, $this->admin, $this->assignment($o, $tech, ['availability_override' => true, 'override_reason' => 'Exceção emergencial autorizada']));
        $this->assertTrue($o->assignments()->sole()->availability_override);
        $this->assertStringContainsString('Exceção emergencial', $o->assignments()->sole()->notes);
    }

    public function test_attendant_assigns_and_transfers_but_cannot_remove(): void
    {
        $actor = User::factory()->create(['role' => 'attendant']);
        $one = $this->tech();
        $two = $this->tech();
        $o = $this->order();
        $this->actingAs($actor)->post(route('admin.service-orders.assign', $o), $this->assignment($o, $one))->assertSessionHasNoErrors();
        $this->post(route('admin.service-orders.assign', $o), $this->assignment($o, $two))->assertSessionHasNoErrors();
        $this->postJson(route('admin.service-orders.assign', $o), $this->assignment($o, null))->assertForbidden();
        $this->assertSame($two->id, $o->refresh()->assigned_technician_id);
    }

    public function test_stale_assignment_version_rejects_conflicting_write(): void
    {
        $o = $this->order();
        $one = $this->tech();
        $two = $this->tech();
        $version = $o->assignment_version;
        app(TeamAssignments::class)->assign($o, $this->admin, $this->assignment($o, $one));
        $this->postJson(route('admin.service-orders.assign', $o), $this->assignment($o, $two, ['assignment_version' => $version]))->assertUnprocessable();
        $this->assertSame($one->id, $o->refresh()->assigned_technician_id);
        $this->assertSame(1, $o->assignments()->count());
    }

    public function test_assignment_and_employee_writes_rollback_on_audit_failure(): void
    {
        $o = $this->order();
        $tech = $this->tech();
        DB::unprepared("CREATE TRIGGER fail_team_assignment BEFORE INSERT ON service_order_assignments BEGIN SELECT RAISE(ABORT, 'Forced assignment failure'); END");
        try {
            app(TeamAssignments::class)->assign($o, $this->admin, $this->assignment($o, $tech));
            $this->fail('Esperava rollback.');
        } catch (QueryException) {
            $this->assertNull($o->refresh()->assigned_technician_id);
            $this->assertSame(0, $o->assignment_version);
            $this->assertSame(0, $o->assignments()->count());
        } finally {
            DB::unprepared('DROP TRIGGER fail_team_assignment');
        }
        $count = User::count();
        DB::unprepared("CREATE TRIGGER fail_team_history BEFORE INSERT ON team_histories BEGIN SELECT RAISE(ABORT, 'Forced team failure'); END");
        try {
            app(TeamService::class)->save($this->admin, $this->data());
            $this->fail('Esperava rollback.');
        } catch (QueryException) {
            $this->assertSame($count, User::count());
            $this->assertSame($count, Employee::count());
        } finally {
            DB::unprepared('DROP TRIGGER fail_team_history');
        }
    }

    public function test_history_has_no_edit_delete_route_and_database_preserves_audit(): void
    {
        $tech = $this->tech();
        $o = $this->order($tech);
        $this->put('/admin/team/assignments/'.$o->id, [])->assertMethodNotAllowed();
        $this->delete('/admin/team/assignments/'.$o->id)->assertMethodNotAllowed();
        try {
            DB::table('service_order_assignments')->delete();
            $this->fail('Esperava bloqueio.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        try {
            DB::table('team_histories')->update(['reason' => 'Alterado']);
            $this->fail('Esperava bloqueio.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(1, $o->assignments()->count());
    }

    public function test_technical_role_cannot_be_removed_with_active_orders(): void
    {
        $tech = $this->tech();
        $o = $this->order($tech);
        $this->invalid(fn () => app(TeamService::class)->save($this->admin, $this->data($tech, ['role' => 'finance']), $tech));
        app(TeamAssignments::class)->assign($o, $this->admin, $this->assignment($o, null));
        app(TeamService::class)->save($this->admin, $this->data($tech, ['role' => 'finance']), $tech);
        $this->assertSame('finance', $tech->refresh()->role->value);
        $this->assertSame(2, $o->assignments()->count());
        $this->assertNotNull($tech->employee->technicianProfile);
    }

    public function test_workload_aggregates_current_active_orders_and_real_deadlines(): void
    {
        $tech = $this->tech();
        foreach (['under_evaluation', 'in_progress', 'quality_check', 'completed', 'ready_for_delivery', 'delivered', 'cancelled'] as $state) {
            $this->order($tech, $state);
        }
        $late = $this->order($tech);
        DB::table('service_orders')->where('id', $late->id)->update(['estimated_completion_at' => now()->subHour()]);
        $row = TeamQueries::workload(['technician_id' => $tech->id])->sole();
        $this->assertSame(4, $row->active_orders);
        $this->assertSame(1, $row->evaluation_orders);
        $this->assertSame(1, $row->execution_orders);
        $this->assertSame(1, $row->quality_orders);
        $this->assertSame(1, $row->overdue_orders);
        $this->assertSame(0, TeamQueries::workload(['technician_id' => $tech->id, 'from' => today()->addDay()->toDateString()])->sole()->active_orders);
        app(TeamAssignments::class)->assign($late, $this->admin, $this->assignment($late, null));
        $this->assertSame(3, TeamQueries::workload(['technician_id' => $tech->id])->sole()->active_orders);
    }

    public function test_technician_dashboard_scope_and_private_assignment_notes(): void
    {
        $one = $this->tech();
        $two = $this->tech();
        $mine = $this->order($one, 'in_progress');
        $other = $this->order($two);
        $mine->quotes()->create(['version' => 1, 'subtotal' => '987.65', 'discount' => '0.00', 'total' => '987.65', 'status' => 'approved', 'prepared_by' => $this->admin->id]);
        app(TeamAssignments::class)->assign($other, $this->admin, $this->assignment($other, $one, ['notes' => 'NOTA INTERNA DE ATRIBUIÇÃO']));
        $this->actingAs($one)->get(route('admin.dashboard'))->assertOk()->assertSee($mine->order_number)->assertDontSee($two->email);
        $this->get(route('admin.service-orders.show', $mine))->assertOk()->assertDontSee('R$ 987,65')->assertDontSee('Histórico de atribuições');
        $this->get(route('admin.service-orders.show', $other))->assertOk()->assertDontSee('NOTA INTERNA DE ATRIBUIÇÃO');
        $this->postJson(route('admin.service-orders.assign', $mine), $this->assignment($mine, $one))->assertForbidden();
        $this->getJson(route('admin.finance.index'))->assertForbidden();
        $this->getJson(route('admin.customers.index'))->assertForbidden();
    }

    public static function roles(): array
    {
        return [['admin', 200, 200, true], ['attendant', 200, 200, false], ['viewer', 403, 200, false], ['finance', 403, 403, false], ['technician', 403, 403, false], ['customer', 403, 403, false]];
    }

    #[DataProvider('roles')]
    public function test_permissions_are_enforced_for_every_profile(string $role, int $dashboard, int $read, bool $manage): void
    {
        $actor = User::factory()->create(['role' => $role]);
        $this->actingAs($actor)->getJson(route('admin.team.index'))->assertStatus($dashboard);
        $this->getJson(route('admin.team.employees.index'))->assertStatus($read);
        $this->getJson(route('admin.team.users.index'))->assertStatus($manage ? 200 : 403);
        $this->postJson(route('admin.team.employees.store'), $this->data())->assertStatus($manage ? 302 : 403);
    }

    public function test_specialties_filters_pages_and_secure_password_flow(): void
    {
        $this->post(route('admin.team.specialties.store'), ['name' => 'Refrigeração', 'is_active' => true])->assertRedirect();
        $s = TechnicalSpecialty::sole();
        $this->postJson(route('admin.team.specialties.store'), ['name' => 'Refrigeracao', 'is_active' => true])->assertUnprocessable();
        $this->put(route('admin.team.specialties.update', $s), ['name' => $s->name, 'is_active' => false])->assertRedirect();
        $this->assertFalse($s->refresh()->is_active);
        $this->getJson(route('admin.team.users.index', ['sort' => 'DROP TABLE', 'page' => -1]))->assertUnprocessable();
        $this->get(route('admin.team.employees.index', ['search' => '%_']))->assertOk()->assertViewHas('employees', fn ($records) => $records->isEmpty());
        $tech = $this->tech();
        $o = $this->order($tech);
        foreach (['admin.team.index', 'admin.team.employees.index', 'admin.team.employees.create', 'admin.team.users.index', 'admin.team.specialties', 'admin.team.workload', 'admin.team.assignments'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('admin.team.employees.show', $tech->employee))->assertOk();
        $this->get(route('admin.team.users.show', $tech))->assertOk();
        $this->get(route('admin.team.users.edit', $tech))->assertOk();
        $this->get(route('admin.team.assignments.show', $o))->assertOk();
        $password = $tech->password;
        $this->postJson(route('admin.team.users.reset', $tech), ['confirmed' => true, 'reason' => 'Pedido do funcionário'])->assertUnprocessable();
        $this->assertSame($password, $tech->refresh()->password);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        Notification::fake();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'smtp']);
        $this->post(route('admin.team.users.reset', $tech), ['confirmed' => true, 'reason' => 'Solicitação segura do funcionário'])->assertSessionHasNoErrors();
        Notification::assertSentTo($tech, ResetPassword::class);
        $this->assertSame(1, DB::table('password_reset_tokens')->where('email', $tech->email)->count());
        $this->assertSame($password, $tech->refresh()->password);
    }

    public function test_technical_catalog_reading_omits_prices_and_costs_on_server(): void
    {
        $tech = $this->tech();
        $category = ProductCategory::create(['name' => 'Categoria técnica', 'is_active' => true]);
        $product = Product::create(['product_category_id' => $category->id, 'code' => 'TECH-PRIVATE', 'name' => 'Peça técnica', 'sale_price' => '987.65', 'reference_cost' => '456.78', 'unit_of_measure' => 'PC', 'is_active' => true]);
        $this->actingAs($tech)->get(route('admin.products.show', $product))->assertOk()->assertDontSee('987,65')->assertDontSee('456,78')
            ->assertViewHas('record', fn ($record) => ! array_key_exists('sale_price', $record->getAttributes()) && ! array_key_exists('reference_cost', $record->getAttributes()));
        $this->get(route('admin.products.index'))->assertOk()->assertDontSee('987,65')
            ->assertViewHas('records', fn ($records) => ! array_key_exists('sale_price', $records->first()->getAttributes()));
    }
}
