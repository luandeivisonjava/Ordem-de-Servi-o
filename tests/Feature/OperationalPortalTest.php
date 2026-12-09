<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Finance\FinancialService;
use App\Services\ServiceOrders\OrderWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OperationalPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite memory required.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(14, 0));
    }

    private function customer(): User
    {
        $user = User::factory()->create(['role' => 'customer']);
        Customer::factory()->create(['user_id' => $user->id, 'name' => $user->name]);

        return $user->load('customer');
    }

    private function order(User $owner, string $status = 'open', ?User $tech = null): ServiceOrder
    {
        $equipment = Equipment::factory()->create(['customer_id' => $owner->customer->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        $order = app(OrderWorkflow::class)->open($admin, ['customer_id' => $owner->customer->id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Teste isolado', 'priority' => 'normal', 'service_type' => 'repair']);
        $order->forceFill(['status' => $status, 'assigned_technician_id' => $tech?->id, 'estimated_completion_at' => now()->subDay()])->save();

        return $order;
    }

    private function account(User $owner, string $type = 'receivable'): FinancialAccount
    {
        $category = FinancialCategory::firstOrCreate(['type' => $type, 'name_key' => $type], ['name' => $type, 'is_active' => true]);

        return app(FinancialService::class)->save(User::factory()->create(['role' => 'admin']), ['type' => $type, 'customer_id' => $owner->customer->id, 'counterparty' => 'Fornecedor isolado', 'financial_category_id' => $category->id, 'description' => 'Conta privada '.$owner->id, 'amount' => '100.03', 'discount' => '0.01', 'addition' => '0.02', 'issued_on' => '2026-12-01', 'due_on' => '2026-12-05', 'reason' => 'Teste isolado', 'confirmed' => true, 'operation_key' => (string) Str::uuid()]);
    }

    public static function roles(): array
    {
        return array_map(fn ($role) => [$role->value], UserRole::cases());
    }

    #[DataProvider('roles')]
    public function test_six_dashboards_use_real_records_without_creating_notifications(string $role): void
    {
        $owner = $this->customer();
        $actor = $role === 'customer' ? $owner : User::factory()->create(['role' => $role]);
        $order = $this->order($owner, 'in_progress', $role === 'technician' ? $actor : null);
        $this->account($owner);
        $response = $this->actingAs($actor)->get(route($actor->role->dashboardRoute()))->assertOk()->assertDontSee('Sem dados integrados');
        $metrics = $response->viewData('metrics');
        if ($role === 'technician') {
            $this->assertSame('1', $metrics['Minhas ordens em execução']);
            $this->assertSame('1', $metrics['Ordens atrasadas']);
            $response->assertSee($order->order_number)->assertDontSee('R$')->assertDontSee('Fluxo de caixa');
            $this->assertNull($response->viewData('cash'));
        } elseif (in_array($role, ['admin', 'finance', 'viewer'])) {
            $this->assertSame('R$ 100,04', $metrics['A receber · saldo pendente atual']);
            $response->assertSee('Fluxo de caixa');
        } elseif ($role === 'attendant') {
            $response->assertDontSee('Fluxo de caixa')->assertDontSee('R$');
        } else {
            $this->assertSame('1', $metrics['Meus equipamentos']);
            $response->assertSee($order->order_number);
        }
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_customer_dashboard_counts_current_states_and_excludes_other_customers(): void
    {
        $owner = $this->customer();
        $foreign = $this->customer();
        foreach (['in_progress', 'awaiting_approval', 'ready_for_delivery', 'delivered', 'cancelled'] as $status) {
            $this->order($owner, $status);
        }
        $secret = $this->order($foreign, 'awaiting_approval');
        $response = $this->actingAs($owner)->get('/portal/dashboard')->assertOk()->assertDontSee($secret->order_number);
        $metrics = $response->viewData('metrics');
        $this->assertSame('2', $metrics['Atendimentos em andamento']);
        $this->assertSame('1', $metrics['Orçamentos aguardando decisão']);
        $this->assertSame('1', $metrics['Equipamentos prontos para retirada']);
        $this->assertSame('2', $metrics['Ordens atrasadas']);
    }

    public static function portalPaths(): array
    {
        return array_map(fn ($path) => [$path], ['/portal/dashboard', '/portal/equipments', '/portal/quotes', '/portal/finance', '/portal/profile', '/portal/service-orders']);
    }

    #[DataProvider('portalPaths')]
    public function test_customer_pages_render_with_independent_navigation(string $path): void
    {
        $this->actingAs($this->customer())->get($path)->assertOk()->assertSee('Meus Equipamentos')->assertSee('Meu Perfil')->assertSee('Notificações');
    }

    public function test_direct_foreign_equipment_order_account_and_statement_urls_are_rejected(): void
    {
        $owner = $this->customer();
        $foreign = $this->customer();
        $order = $this->order($foreign);
        $account = $this->account($foreign);
        $this->actingAs($owner)->get('/portal/equipments/'.$order->equipment_id)->assertNotFound();
        $this->get('/portal/service-orders/'.$order->id)->assertForbidden();
        $this->get('/portal/finance/'.$account->id)->assertNotFound();
        $this->get('/financial-accounts/'.$account->id.'/statement')->assertForbidden();
        $this->get('/portal/finance?customer_id='.$foreign->customer->id)->assertDontSee($account->description);
        $this->get('/portal/equipments?customer_id='.$foreign->customer->id)->assertDontSee($order->equipment->name);
    }

    public function test_current_equipment_ownership_does_not_reveal_other_customers_order_history(): void
    {
        $old = $this->customer();
        $new = $this->customer();
        $order = $this->order($old);
        $order->equipment->update(['customer_id' => $new->customer->id]);
        $this->actingAs($new)->get('/portal/equipments/'.$order->equipment_id)->assertOk()->assertDontSee($order->order_number);
        $this->actingAs($old)->get('/portal/equipments/'.$order->equipment_id)->assertNotFound();
        $this->get('/portal/service-orders/'.$order->id)->assertOk();
    }

    public function test_portal_profile_updates_only_allowed_data_and_preserves_credentials(): void
    {
        $owner = $this->customer();
        $password = $owner->password;
        $email = $owner->email;
        $owner->customer->update(['notes' => 'Nota restrita']);
        $this->actingAs($owner)->patch('/portal/profile', ['name' => 'Nome atualizado', 'phone' => '(11) 91234-5678', 'notes' => ''])->assertRedirect('/portal/profile');
        $this->assertSame('Nome atualizado', $owner->fresh()->name);
        $this->assertSame('11912345678', $owner->fresh()->phone);
        $this->assertSame('Nota restrita', $owner->customer->fresh()->notes);
        $this->assertSame($password, $owner->fresh()->password);
        $this->assertSame($email, $owner->fresh()->email);
        $this->patchJson('/portal/profile', ['name' => 'Nome atualizado', 'role' => 'admin', 'customer_id' => 999])->assertUnprocessable();
        $this->assertSame(UserRole::Customer, $owner->fresh()->role);
    }

    #[DataProvider('roles')]
    public function test_profile_cannot_be_used_by_staff_or_as_a_financial_write_endpoint(string $role): void
    {
        if ($role === 'customer') {
            $actor = $this->customer();
            $account = $this->account($actor);
            $this->actingAs($actor)->post('/admin/finance/accounts/'.$account->id.'/settle', [])->assertForbidden();
        } else {
            $actor = User::factory()->create(['role' => $role]);
            $this->actingAs($actor)->get('/portal/profile')->assertForbidden();
            $this->patch('/portal/profile', ['name' => 'Alteração indevida'])->assertForbidden();
        }
    }

    public function test_financial_summary_and_portal_history_reuse_actual_ledger(): void
    {
        $owner = $this->customer();
        $account = $this->account($owner);
        $admin = User::factory()->create(['role' => 'admin']);
        $entry = app(FinancialService::class)->record($admin, $account, ['operation_key' => (string) Str::uuid(), 'amount' => '20.01', 'payment_method' => 'pix', 'occurred_at' => '2026-12-08T10:00', 'notes' => 'Nota administrativa secreta', 'confirmed' => true]);
        $this->actingAs($owner)->get('/portal/finance/'.$account->id)->assertOk()->assertSee('20,01')->assertSee('80,03')->assertDontSee('Nota administrativa secreta')->assertDontSee('Estornar');
        $response = $this->actingAs($admin)->get('/admin/dashboard?period=today')->assertOk();
        $this->assertSame('R$ 20,01', $response->viewData('metrics')['Recebimentos líquidos no período']);
        app(FinancialService::class)->record($admin, $account, ['operation_key' => (string) Str::uuid(), 'occurred_at' => '2026-12-08T11:00', 'notes' => 'Estorno isolado', 'confirmed' => true], $entry);
        $response = $this->get('/admin/dashboard?period=today')->assertOk();
        $this->assertSame('R$ 0,00', $response->viewData('metrics')['Recebimentos líquidos no período']);
    }

    public static function decisions(): array
    {
        return [['approved'], ['rejected']];
    }

    #[DataProvider('decisions')]
    public function test_customer_budget_decision_reuses_existing_locked_workflow(string $decision): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, 'awaiting_approval');
        $quote = $order->quotes()->create(['version' => 1, 'subtotal' => '10.00', 'discount' => '0.00', 'total' => '10.00', 'status' => 'pending', 'prepared_by' => $order->opened_by]);
        $this->actingAs($owner)->get('/portal/quotes?status=pending')->assertOk()->assertSee($order->order_number);
        $this->get('/portal/service-orders/'.$order->id)->assertOk()->assertSee('Confirmar decisão');
        $this->post('/portal/service-orders/'.$order->id.'/decision', ['quote_id' => $quote->id, 'decision' => $decision, 'notes' => 'Decisão registrada no teste'])->assertRedirect();
        $this->assertSame($decision, $quote->fresh()->status);
        $this->post('/portal/service-orders/'.$order->id.'/decision', ['quote_id' => $quote->id, 'decision' => 'approved'])->assertSessionHasErrors();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_foreign_budget_and_rejection_without_reason_are_rejected(): void
    {
        $owner = $this->customer();
        $foreign = $this->customer();
        $order = $this->order($foreign, 'awaiting_approval');
        $quote = $order->quotes()->create(['version' => 1, 'subtotal' => '1.00', 'discount' => '0.00', 'total' => '1.00', 'status' => 'pending', 'prepared_by' => $order->opened_by]);
        $this->actingAs($owner)->post('/portal/service-orders/'.$order->id.'/decision', ['quote_id' => $quote->id, 'decision' => 'approved'])->assertForbidden();
        $this->actingAs($foreign)->postJson('/portal/service-orders/'.$order->id.'/decision', ['quote_id' => $quote->id, 'decision' => 'rejected'])->assertUnprocessable();
        $this->assertSame('pending', $quote->fresh()->status);
    }

    public function test_filters_pagination_and_constant_query_count_for_equipment_list(): void
    {
        $owner = $this->customer();
        Equipment::factory()->count(16)->create(['customer_id' => $owner->customer->id, 'name' => 'Equipamento pesquisável']);
        $this->actingAs($owner);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get('/portal/equipments?search=pesquisável')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(16, $response->viewData('equipments')->total());
        $this->assertCount(15, $response->viewData('equipments'));
        $this->assertLessThan(15, $count);
        $this->get('/portal/equipments?search=pesquisável&page=2')->assertViewHas('equipments', fn ($rows) => $rows->count() === 1);
        $this->getJson('/portal/equipments?page=-1')->assertUnprocessable();
        $this->getJson('/admin/dashboard?period=invalid')->assertForbidden();
    }

    public function test_technician_dashboard_does_not_load_foreign_orders_or_financial_queries(): void
    {
        $owner = $this->customer();
        $one = User::factory()->create(['role' => 'technician']);
        $two = User::factory()->create(['role' => 'technician']);
        $mine = $this->order($owner, 'approved', $one);
        $foreign = $this->order($owner, 'in_progress', $two);
        $mine->workLogs()->create(['technician_id' => $one->id, 'description' => 'Atividade própria', 'work_started_at' => now()]);
        $mine->workLogs()->create(['technician_id' => $two->id, 'description' => 'Atividade de outro técnico', 'work_started_at' => now()]);
        $this->actingAs($one);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get('/admin/dashboard')->assertOk()->assertSee($mine->order_number)->assertDontSee($foreign->order_number)->assertSee('Atividade própria')->assertDontSee('Atividade de outro técnico')->assertDontSee('R$');
        $sql = implode(' ', array_column(DB::getQueryLog(), 'query'));
        DB::disableQueryLog();
        $this->assertStringNotContainsString('financial_accounts', $sql);
        $this->assertStringNotContainsString('financial_entries', $sql);
        $this->get('/admin/service-orders/'.$foreign->id)->assertForbidden();
        $this->get('/admin/finance')->assertForbidden();
    }

    public function test_customer_sees_only_released_diagnosis_and_completed_work_summary(): void
    {
        $owner = $this->customer();
        $order = $this->order($owner, 'quality_check');
        $order->forceFill(['solution_description' => 'Solução em preparação', 'final_result' => 'Resultado pendente'])->save();
        $assessment = $order->assessments()->create(['technician_id' => $order->opened_by, 'identified_problem' => 'Problema interno', 'diagnosis' => 'Diagnóstico privado', 'recommended_services' => 'Serviço', 'assessed_at' => now(), 'customer_visible' => false]);
        $this->actingAs($owner)->get('/portal/service-orders/'.$order->id)->assertOk()->assertDontSee('Diagnóstico privado')->assertDontSee('Solução em preparação');
        $assessment->update(['customer_visible' => true]);
        $order->forceFill(['completed_at' => now(), 'status' => 'completed'])->save();
        $this->get('/portal/service-orders/'.$order->id)->assertOk()->assertSee('Diagnóstico privado')->assertSee('Solução em preparação')->assertSee('Resultado pendente');
    }

    public function test_profile_validation_and_portal_financial_filters_are_enforced(): void
    {
        $owner = $this->customer();
        $account = $this->account($owner);
        $this->actingAs($owner)->get('/portal/finance?status=overdue')->assertViewHas('accounts', fn ($rows) => $rows->total() === 1);
        $this->getJson('/portal/finance?status=approved')->assertUnprocessable();
        $this->patchJson('/portal/profile', ['name' => 'X', 'phone' => 'invalid', 'state' => 'XX'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone', 'state']);
        $this->get('/portal/profile')->assertDontSee('Nota administrativa');
    }

    public function test_dashboard_queries_stay_bounded_with_multiple_recent_orders(): void
    {
        $owner = $this->customer();
        $admin = User::factory()->create(['role' => 'admin']);
        for ($i = 0; $i < 12; $i++) {
            $this->order($owner, 'open');
        }
        $this->actingAs($admin);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get('/admin/dashboard')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThan(40, $count);
        $this->assertCount(5, $response->viewData('orders'));
        $this->assertSame(12, $response->viewData('orders')->total());
        $this->getJson('/admin/dashboard?period=custom&from=2026-12-08&until=2026-01-01')->assertUnprocessable();
    }
}
