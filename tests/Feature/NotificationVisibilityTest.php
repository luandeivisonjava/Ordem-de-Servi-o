<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Equipment;
use App\Models\FinancialCategory;
use App\Models\User;
use App\Services\Finance\FinancialService;
use App\Services\Notifications\InternalNotifications;
use App\Services\ServiceOrders\OrderWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite memory required.');
        }
    }

    private function publish(User $user, string $kind = 'equipment', ?int $id = null, string $key = 'visibility')
    {
        return app(InternalNotifications::class)->record($user, ['origin_key' => $key, 'kind' => $kind, 'entity_id' => $id,
            'title' => 'Evento contextual reservado', 'message' => 'Informação contextual reservada']);
    }

    private function assertNeutral(User $user, $notice): void
    {
        $this->actingAs($user)->get('/notifications')->assertOk()->assertSee('Notificação indisponível')
            ->assertDontSee('Evento contextual reservado')->assertDontSee('Informação contextual reservada')
            ->assertDontSee(route('notifications.open', $notice->id), false);
        $this->get('/notifications/'.$notice->id.'/open')->assertForbidden();
        $this->assertSame('Evento contextual reservado', $notice->fresh()->data['title']);
    }

    public function test_authorized_reference_and_noncontextual_general_notice_remain_visible(): void
    {
        $user = User::factory()->create(['role' => 'attendant']);
        $equipment = Equipment::factory()->create();
        $notice = $this->publish($user, id: $equipment->id);
        $this->publish($user, 'general', key: 'general');
        $this->actingAs($user)->get('/notifications')->assertOk()->assertSee('Evento contextual reservado')->assertDontSee('Notificação indisponível');
        $this->get('/notifications/'.$notice->id.'/open')->assertRedirect(route('admin.equipments.show', $equipment));
    }

    public function test_role_change_hides_old_context_after_permission_revocation(): void
    {
        $user = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create();
        $notice = $this->publish($user, id: $equipment->id);
        $user->forceFill(['role' => 'technician'])->save();
        $this->assertNeutral($user, $notice);
    }

    public function test_customer_ownership_transfer_neutralizes_without_changing_read_state_or_history(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $equipment = Equipment::factory()->create(['customer_id' => $customer->id]);
        $notice = $this->publish($user, id: $equipment->id);
        $notice->markAsRead();
        $readAt = $notice->fresh()->read_at;
        $createdAt = $notice->created_at;
        $equipment->update(['customer_id' => Customer::factory()->create()->id]);
        $this->assertNeutral($user, $notice);
        $this->get('/notifications?state=read&kind=equipment')->assertViewHas('notifications', function ($rows) use ($readAt, $createdAt) {
            return $rows->total() === 1 && $rows->first()->read_at->equalTo($readAt) && $rows->first()->created_at->equalTo($createdAt);
        });
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_former_finance_user_cannot_read_old_payment_context_as_a_technician(): void
    {
        $user = User::factory()->create(['role' => 'finance']);
        $category = FinancialCategory::create(['name' => 'Receitas', 'name_key' => 'receitas', 'type' => 'receivable', 'is_active' => true]);
        $account = app(FinancialService::class)->save($user, ['type' => 'receivable', 'customer_id' => Customer::factory()->create()->id, 'financial_category_id' => $category->id,
            'description' => 'Teste', 'amount' => '10.00', 'discount' => '0', 'addition' => '0', 'issued_on' => '2026-12-01', 'due_on' => '2026-12-09',
            'confirmed' => true, 'reason' => 'Teste', 'operation_key' => (string) Str::uuid()]);
        $notice = $this->publish($user, 'account', $account->id);
        $this->actingAs($user)->get('/notifications')->assertSee('Evento contextual reservado');
        $user->forceFill(['role' => 'technician'])->save();
        $this->assertNeutral($user, $notice);
    }

    public function test_technician_removed_from_order_loses_notification_context(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $admin = User::factory()->create(['role' => 'admin']);
        $equipment = Equipment::factory()->create();
        $order = app(OrderWorkflow::class)->open($admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id,
            'reported_problem' => 'Teste', 'service_type' => 'repair', 'priority' => 'normal']);
        $order->forceFill(['assigned_technician_id' => $tech->id])->save();
        $notice = $this->publish($tech, 'service_order', $order->id);
        $order->forceFill(['assigned_technician_id' => null])->save();
        $this->assertNeutral($tech, $notice);
    }

    public function test_missing_or_unknown_reference_is_neutral_and_unread_can_still_be_marked_read(): void
    {
        $user = User::factory()->create();
        $notice = $this->publish($user, 'general');
        $notice->update(['data' => ['kind' => 'equipment', 'entity_id' => 999999, 'title' => 'Evento contextual reservado', 'message' => 'Informação contextual reservada']]);
        $this->assertNeutral($user, $notice);
        $this->assertNull($notice->fresh()->read_at);
        $this->patch('/notifications/'.$notice->id.'/read')->assertRedirect('/notifications');
        $this->assertNotNull($notice->fresh()->read_at);
        $notice->update(['data' => ['kind' => 'unknown', 'title' => 'Evento contextual reservado']]);
        $this->assertNeutral($user, $notice);
    }

    public function test_authorization_is_batched_and_preserves_filters_pagination_and_storage(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $equipment = Equipment::factory()->create(['customer_id' => $customer->id]);
        for ($i = 0; $i < 17; $i++) {
            $this->publish($user, id: $equipment->id, key: 'page-'.$i);
        }
        $equipment->update(['customer_id' => Customer::factory()->create()->id]);
        DB::enableQueryLog();
        $this->actingAs($user)->get('/notifications?state=unread&kind=equipment')->assertOk()
            ->assertViewHas('notifications', fn ($rows) => $rows->total() === 17 && $rows->count() === 15 && ! $rows->first()->reference_available);
        $queries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains(strtolower($query['query']), 'from "equipments"'));
        DB::disableQueryLog();
        $this->assertCount(1, $queries);
        $this->get('/notifications?state=unread&kind=equipment&page=2')->assertViewHas('notifications', fn ($rows) => $rows->count() === 2 && str_contains($rows->url(1), 'kind=equipment'));
        $this->get('/notifications?state=read&kind=equipment')->assertSee('Nenhuma notificação encontrada.');
        $this->assertSame(17, $user->inbox()->where('data->title', 'Evento contextual reservado')->count());
    }
}
