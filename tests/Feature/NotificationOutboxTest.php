<?php

namespace Tests\Feature;

use App\Jobs\ProcessNotificationOutbox;
use App\Models\Equipment;
use App\Models\FinancialCategory;
use App\Models\InternalNotification;
use App\Models\NotificationOutbox;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\TechnicalSpecialty;
use App\Models\User;
use App\Services\Finance\FinancialService;
use App\Services\Notifications\InternalNotifications;
use App\Services\Notifications\OutboxAlerts;
use App\Services\Notifications\OutboxDelivery;
use App\Services\Notifications\OutboxDispatcher;
use App\Services\Notifications\OutboxProcessor;
use App\Services\Notifications\OutboxRecorder;
use App\Services\ServiceOrders\OrderQuotes;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Stock\StockService;
use App\Services\Team\TeamService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationOutboxTest extends TestCase
{
    private User $admin;

    private User $attendant;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite memory required.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->beforeRefreshingDatabase();
        Artisan::call('migrate:fresh', ['--force' => true]);
        RefreshDatabaseState::$migrated = false;
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(12, 0));
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->attendant = User::factory()->create(['role' => 'attendant']);
    }

    private function order()
    {
        $equipment = Equipment::factory()->create();

        return app(OrderWorkflow::class)->open($this->admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Nota privada não publicável', 'service_type' => 'repair', 'priority' => 'normal']);
    }

    private function processAll(): void
    {
        foreach (NotificationOutbox::where('status', 'pending')->get() as $event) {
            app(OutboxProcessor::class)->process($event->id);
        }
    }

    private function customer($order): User
    {
        $user = User::factory()->create(['role' => 'customer']);
        $order->customer->forceFill(['user_id' => $user->id])->save();
        $order->unsetRelation('customer');

        return $user;
    }

    public function test_business_commit_persists_outbox_without_synchronous_notification(): void
    {
        $order = $this->order();
        $event = NotificationOutbox::sole();
        $this->assertSame($order->id, $event->subject_id);
        $this->assertSame($this->attendant->id, $event->recipient_id);
        $this->assertSame('pending', $event->status);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->processAll();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('processed', $event->fresh()->status);
        app(OutboxProcessor::class)->process($event->id);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_outer_rollback_removes_order_history_and_outbox(): void
    {
        DB::beginTransaction();
        $this->order();
        $this->assertDatabaseCount('notification_outbox', 1);
        DB::rollBack();
        $this->assertDatabaseCount('notification_outbox', 0);
        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('service_order_status_histories', 0);
    }

    public function test_failed_outbox_insert_rolls_back_the_business_operation(): void
    {
        $this->mock(OutboxRecorder::class)->shouldReceive('order')->once()->andThrow(new \RuntimeException('unavailable'));
        try {
            $this->order();
            $this->fail('Expected failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('unavailable', $e->getMessage());
        }
        $this->assertDatabaseCount('service_orders', 0);
        $this->assertDatabaseCount('service_order_status_histories', 0);
    }

    public function test_dispatch_is_async_deduplicated_and_queue_worker_delivers(): void
    {
        $this->order();
        $dispatcher = app(OutboxDispatcher::class);
        $this->assertSame(1, $dispatcher->dispatch(100));
        $this->assertSame(0, $dispatcher->dispatch(100));
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('notifications', 0);
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'notifications', '--once' => true, '--stop-when-empty' => true])->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame('processed', NotificationOutbox::sole()->status);
    }

    public function test_dispatch_cannot_observe_an_uncommitted_business_transaction(): void
    {
        DB::beginTransaction();
        $this->order();
        try {
            app(OutboxDispatcher::class)->dispatch(1);
            $this->fail('Expected guard');
        } catch (\LogicException) {
            $this->assertDatabaseCount('jobs', 0);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('notification_outbox', 0);
    }

    public function test_retry_limits_backoff_and_logs_do_not_contain_exception_details(): void
    {
        config(['notification_outbox.max_attempts' => 2, 'notification_outbox.backoff' => [30, 120]]);
        Log::spy();
        $this->order();
        $event = NotificationOutbox::sole();
        $this->mock(OutboxDelivery::class)->shouldReceive('deliver')->twice()->andThrow(new \RuntimeException('secret amount customer password'));
        $processor = app(OutboxProcessor::class);
        $processor->process($event->id);
        $this->assertSame('pending', $event->fresh()->status);
        $this->assertSame('delivery_failed', $event->fresh()->last_error);
        $this->assertSame(now()->addSeconds(30)->timestamp, $event->fresh()->available_at->timestamp);
        $processor->process($event->id);
        $this->assertSame(1, $event->fresh()->attempts);
        $this->travel(31)->seconds();
        $processor->process($event->id);
        $processor->process($event->id);
        $this->assertSame('failed', $event->fresh()->status);
        $this->assertSame(2, $event->fresh()->total_attempts);
        Log::shouldHaveReceived('warning')->twice()->with('Internal notification delivery failed.', ['outbox_id' => $event->id, 'reason' => 'delivery_failed']);
    }

    public function test_notice_and_processed_state_roll_back_together_on_delivery_failure(): void
    {
        $this->order();
        $event = NotificationOutbox::sole();
        $this->mock(OutboxDelivery::class)->shouldReceive('deliver')->once()->andReturnUsing(function ($event) {
            (new OutboxDelivery)->deliver($event);
            throw new \RuntimeException('after write');
        });
        app(OutboxProcessor::class)->process($event->id);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame('pending', $event->fresh()->status);
    }

    public function test_active_lease_blocks_second_claim_and_expired_lease_is_recovered(): void
    {
        $this->order();
        $event = NotificationOutbox::sole();
        $processor = app(OutboxProcessor::class);
        $old = $processor->claim($event->id);
        $this->assertNotNull($old);
        $this->assertNull($processor->claim($event->id));
        $this->travel(181)->seconds();
        $processor->process($event->id);
        $this->assertSame('processed', $event->fresh()->status);
        $this->assertSame(2, $event->fresh()->attempts);
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_dispatch_recovers_crash_between_enqueue_marker_and_queue_publication(): void
    {
        $this->order();
        $event = NotificationOutbox::sole();
        $event->update(['dispatched_at' => now()]);
        Bus::fake();
        $dispatcher = app(OutboxDispatcher::class);
        $this->assertSame(0, $dispatcher->dispatch(100));
        $this->travel(181)->seconds();
        $this->assertSame(1, $dispatcher->dispatch(100));
        Bus::assertDispatched(ProcessNotificationOutbox::class, 1);
    }

    public function test_administrative_retry_requires_active_admin_failed_state_and_confirmation(): void
    {
        $this->order();
        $event = NotificationOutbox::sole();
        $event->update(['status' => 'failed', 'attempts' => 5, 'total_attempts' => 5]);
        $this->artisan('notifications:retry', ['id' => $event->id, '--actor' => $this->attendant->id, '--confirm' => true])->assertFailed();
        $this->artisan('notifications:retry', ['id' => $event->id, '--actor' => $this->admin->id])->assertFailed();
        $this->admin->forceFill(['is_active' => false])->save();
        $this->artisan('notifications:retry', ['id' => $event->id, '--actor' => $this->admin->id, '--confirm' => true])->assertFailed();
        $this->admin->forceFill(['is_active' => true])->save();
        $this->artisan('notifications:retry', ['id' => $event->id, '--actor' => $this->admin->id, '--confirm' => true])->assertSuccessful();
        $event->refresh();
        $this->assertSame(0, $event->attempts);
        $this->assertSame(5, $event->total_attempts);
        $this->assertSame(1, $event->retry_count);
        $this->assertSame($this->admin->id, $event->retried_by);
        $this->processAll();
        $this->artisan('notifications:retry', ['id' => $event->id, '--actor' => $this->admin->id, '--confirm' => true])->assertFailed();
    }

    public static function orderEvents(): array
    {
        return [['quote_prepared'], ['quote_approved'], ['quote_rejected'], ['assessment'], ['completed'], ['ready_for_delivery'], ['cancelled']];
    }

    #[DataProvider('orderEvents')]
    public function test_real_order_workflow_events_use_generic_authorized_templates(string $event): void
    {
        $order = $this->order();
        $customer = $this->customer($order);
        NotificationOutbox::query()->delete();
        $state = match ($event) {
            'quote_prepared' => 'awaiting_approval','quote_approved' => 'approved','quote_rejected' => 'rejected',default => $event === 'assessment' ? 'under_evaluation' : $event
        };
        $order->forceFill(['status' => $state])->save();
        if (str_starts_with($event, 'quote_')) {
            $order->quotes()->create(['version' => 1, 'status' => $event === 'quote_prepared' ? 'pending' : ($event === 'quote_approved' ? 'approved' : 'rejected'), 'subtotal' => '99.00', 'discount' => '0.00', 'total' => '99.00', 'prepared_by' => $this->admin->id]);
        }
        $type = match ($event) {
            'quote_approved','quote_rejected' => 'quote_decided','completed','ready_for_delivery','cancelled' => 'transition',default => $event
        };
        DB::transaction(fn () => app(OrderWorkflow::class)->event($order, $this->admin, null, $type, 'private information R$ 99,00'));
        $this->assertGreaterThan(0, NotificationOutbox::count());
        $this->processAll();
        $notices = InternalNotification::all();
        $this->assertNotEmpty($notices);
        foreach ($notices as $notice) {
            $this->assertStringNotContainsString('99,00', json_encode($notice->data));
            $this->assertStringNotContainsString('private information', json_encode($notice->data));
        }
        if (in_array($event, ['quote_prepared', 'ready_for_delivery'], true)) {
            $this->assertSame([$customer->id], $notices->pluck('notifiable_id')->all());
        }
        $this->assertFalse($notices->contains('notifiable_id', $this->admin->id));
    }

    public function test_assignment_only_notifies_the_current_technician_and_excludes_other_staff(): void
    {
        $specialty = TechnicalSpecialty::create(['name' => 'Isolated specialty', 'is_active' => true]);
        $tech = app(TeamService::class)->save($this->admin, ['name' => 'Técnico isolado', 'email' => 'outbox-tech@example.test', 'phone' => null, 'role' => 'technician', 'employee_code' => 'OUTBOX-1', 'status' => 'active', 'is_active' => true, 'confirmed' => true, 'reason' => 'Teste', 'specialty_ids' => [$specialty->id], 'is_available' => true]);
        $foreign = User::factory()->create(['role' => 'technician']);
        $finance = User::factory()->create(['role' => 'finance']);
        $order = $this->order();
        NotificationOutbox::query()->delete();
        app(OrderWorkflow::class)->assign($order, $this->admin, ['assigned_technician_id' => $tech->id, 'assignment_version' => 0, 'notes' => 'Assigned']);
        $this->assertSame([$tech->id], NotificationOutbox::pluck('recipient_id')->all());
        $order->refresh()->forceFill(['assigned_technician_id' => $foreign->id])->save();
        $this->processAll();
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame('skipped_authorization', NotificationOutbox::sole()->outcome);
    }

    public function test_customer_link_change_and_user_deactivation_prevent_delivery(): void
    {
        $order = $this->order();
        $customer = $this->customer($order);
        $foreign = User::factory()->create(['role' => 'customer']);
        NotificationOutbox::query()->delete();
        $order->forceFill(['status' => 'ready_for_delivery'])->save();
        DB::transaction(fn () => app(OrderWorkflow::class)->event($order, $this->admin, null, 'transition'));
        $order->customer->forceFill(['user_id' => $foreign->id])->save();
        $this->processAll();
        $this->assertDatabaseCount('notifications', 0);
        $order = $this->order();
        $this->attendant->forceFill(['is_active' => false])->save();
        $this->processAll();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_irrelevant_events_do_not_enqueue_and_recorder_refuses_nontransactional_use(): void
    {
        $order = $this->order();
        NotificationOutbox::query()->delete();
        foreach (['work_logged', 'quality_checked', 'stock_movement', 'received'] as $type) {
            app(OrderWorkflow::class)->event($order, $this->admin, null, $type);
        }
        $this->assertDatabaseCount('notification_outbox', 0);
        $this->expectException(\LogicException::class);
        app(OutboxRecorder::class)->record('test', 'opened', 'service_order', $order, $this->admin->id);
    }

    public function test_financial_events_only_reach_finance_and_admin_not_clients_or_technicians(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $order = $this->order();
        $customer = $this->customer($order);
        User::factory()->create(['role' => 'technician']);
        $category = FinancialCategory::create(['name' => 'Receitas', 'name_key' => 'receitas', 'type' => 'receivable', 'is_active' => true]);
        $service = app(FinancialService::class);
        $account = $service->save($this->admin, ['type' => 'receivable', 'customer_id' => $order->customer_id, 'financial_category_id' => $category->id, 'description' => 'Private account', 'amount' => '100.00', 'discount' => '0', 'addition' => '0', 'issued_on' => '2026-12-01', 'due_on' => '2026-12-08', 'confirmed' => true, 'reason' => 'test', 'operation_key' => (string) Str::uuid()]);
        NotificationOutbox::query()->delete();
        $entry = $service->record($this->admin, $account, ['amount' => '10.00', 'payment_method' => 'pix', 'occurred_at' => '2026-12-09T10:00', 'confirmed' => true, 'notes' => 'Private financial details', 'operation_key' => (string) Str::uuid()]);
        $service->record($this->admin, $account, ['occurred_at' => '2026-12-09T11:00', 'confirmed' => true, 'notes' => 'Private reversal', 'operation_key' => (string) Str::uuid()], $entry);
        $this->assertSame([$finance->id], NotificationOutbox::distinct()->pluck('recipient_id')->all());
        $this->processAll();
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(0, $customer->inbox()->count());
    }

    public function test_alert_scanning_is_deduplicated_and_does_not_alert_cleared_conditions(): void
    {
        $category = ProductCategory::create(['name' => 'Stock', 'is_active' => true]);
        $product = Product::create(['product_category_id' => $category->id, 'code' => 'LOW-1', 'name' => 'Product', 'unit_of_measure' => 'UN', 'reference_cost' => '0.00', 'sale_price' => '1.00', 'is_active' => true]);
        app(StockService::class)->minimum($this->admin, $product, '2');
        app(OutboxAlerts::class)->scan();
        $count = NotificationOutbox::count();
        $this->assertSame(2, $count);
        app(OutboxAlerts::class)->scan();
        $this->assertSame($count, NotificationOutbox::count());
        $product->update(['is_active' => false]);
        $this->processAll();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_commands_report_counts_validate_limits_and_forbid_sync_transport(): void
    {
        $this->order();
        $this->artisan('notifications:status')->expectsOutput('pending: 1')->assertSuccessful();
        $this->artisan('notifications:dispatch', ['--limit' => 0])->assertFailed();
        config(['notification_outbox.connection' => 'sync']);
        $this->artisan('notifications:dispatch')->assertFailed();
    }

    public function test_queue_failure_keeps_pending_event_and_records_only_a_sanitized_code(): void
    {
        $this->order();
        Log::spy();
        Bus::shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('secret payload'));
        $this->assertSame(0, app(OutboxDispatcher::class)->dispatch(100));
        $event = NotificationOutbox::sole();
        $this->assertSame('pending', $event->status);
        $this->assertNull($event->dispatched_at);
        $this->assertSame('queue_dispatch_failed', $event->last_error);
        $this->assertSame(0, $event->attempts);
        Log::shouldHaveReceived('warning')->once()->with('Internal notification queue dispatch failed.', ['outbox_id' => $event->id, 'reason' => 'queue_dispatch_failed']);
    }

    public function test_actual_budget_approval_and_ready_workflow_notify_without_private_content(): void
    {
        $order = $this->order();
        $customer = $this->customer($order);
        $workflow = app(OrderWorkflow::class);
        $quotes = app(OrderQuotes::class);
        $order->forceFill(['status' => 'under_evaluation'])->save();
        $workflow->assess($order, $this->admin, ['identified_problem' => 'Private fault', 'diagnosis' => 'Private diagnosis', 'recommended_services' => 'Repair']);
        $quotes->prepare($order, $this->admin, ['items' => [['item_type' => 'service', 'description' => 'Repair', 'quantity' => 1, 'unit_price' => '123.45']], 'notes' => 'Customer terms']);
        $this->processAll();
        $this->assertSame(1, $customer->inbox()->count());
        $quotes->decide($order, $customer, ['quote_id' => $order->quotes()->latest('version')->value('id'), 'decision' => 'approved']);
        $workflow->transition($order, $this->admin, ['status' => 'in_progress']);
        $workflow->work($order, $this->admin, ['description' => 'Internal work', 'work_started_at' => now()]);
        $workflow->transition($order, $this->admin, ['status' => 'quality_check', 'solution_description' => 'Completed repair']);
        $workflow->quality($order, $this->admin, ['procedures' => 'Internal tests', 'result' => 'passed']);
        $workflow->transition($order, $this->admin, ['status' => 'completed', 'final_result' => 'Passed']);
        $workflow->transition($order, $this->admin, ['status' => 'ready_for_delivery']);
        $this->processAll();
        $this->assertSame(2, $customer->inbox()->count());
        foreach ($customer->inbox()->get() as $notice) {
            $payload = json_encode($notice->data);
            $this->assertStringNotContainsString('123.45', $payload);
            $this->assertStringNotContainsString('Private', $payload);
            $this->assertStringNotContainsString('Internal', $payload);
        }
        $this->assertDatabaseHas('notification_outbox', ['event_type' => 'quote_approved', 'status' => 'processed']);
        $this->assertDatabaseHas('notification_outbox', ['event_type' => 'completed', 'status' => 'processed']);
    }

    public function test_overdue_alert_only_reaches_finance_and_is_once_per_due_date(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $category = FinancialCategory::create(['name' => 'Payables', 'name_key' => 'payables', 'type' => 'payable', 'is_active' => true]);
        $account = app(FinancialService::class)->save($this->admin, ['type' => 'payable', 'counterparty' => 'Private supplier', 'financial_category_id' => $category->id, 'description' => 'Private amount', 'amount' => '123.45', 'discount' => '0', 'addition' => '0', 'issued_on' => '2026-12-01', 'due_on' => '2026-12-08', 'confirmed' => true, 'reason' => 'test', 'operation_key' => (string) Str::uuid()]);
        app(OutboxAlerts::class)->scan();
        $this->assertSame(2, NotificationOutbox::count());
        $this->travel(1)->days();
        app(OutboxAlerts::class)->scan();
        $this->assertSame(2, NotificationOutbox::count());
        $this->processAll();
        $this->assertSame(1, $finance->inbox()->count());
        $this->assertSame(0, $this->attendant->inbox()->count());
        $this->assertStringNotContainsString('Private supplier', json_encode($finance->inbox()->first()->data));
    }

    public function test_expired_final_attempt_fails_instead_of_running_a_sixth_attempt(): void
    {
        config(['notification_outbox.max_attempts' => 1]);
        $this->order();
        $event = NotificationOutbox::sole();
        $processor = app(OutboxProcessor::class);
        $processor->claim($event->id);
        $this->travel(181)->seconds();
        $processor->process($event->id);
        $this->assertSame('failed', $event->fresh()->status);
        $this->assertSame('attempts_exhausted', $event->fresh()->last_error);
        $this->assertSame(1, $event->fresh()->attempts);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_role_revocation_between_event_and_worker_skips_delivery(): void
    {
        $this->order();
        $this->attendant->forceFill(['role' => 'viewer'])->save();
        $this->processAll();
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame('skipped_authorization', NotificationOutbox::sole()->outcome);
    }

    public function test_active_stock_alert_reuses_publisher_and_an_authorized_product_link(): void
    {
        $category = ProductCategory::create(['name' => 'Minimum', 'is_active' => true]);
        $product = Product::create(['product_category_id' => $category->id, 'code' => 'MIN-2', 'name' => 'Product', 'unit_of_measure' => 'UN', 'reference_cost' => '0.00', 'sale_price' => '1.00', 'is_active' => true]);
        app(StockService::class)->minimum($this->admin, $product, '2');
        app(OutboxAlerts::class)->scan();
        $this->processAll();
        $notice = $this->attendant->inbox()->sole();
        $this->assertSame('product', $notice->data['kind']);
        $this->assertSame(route('admin.stock.products.show', $product), app(InternalNotifications::class)->target($this->attendant, $notice->data));
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_dispatch_result_and_command_distinguish_empty_and_successful_batches(): void
    {
        $this->assertSame(['found' => 0, 'published' => 0, 'failed' => 0], app(OutboxDispatcher::class)->dispatchWithResult(1));
        $this->artisan('notifications:dispatch', ['--limit' => 1])->expectsOutput('Nenhum evento pendente disponível.')->assertSuccessful();
        $this->order();
        $this->artisan('notifications:dispatch', ['--limit' => 1000])->expectsOutput('Eventos encontrados: 1; publicados: 1; falhas: 0.')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('notifications:dispatch', ['--limit' => 1001])->assertFailed();
        $this->artisan('notifications:dispatch', ['--limit' => -1])->assertFailed();
    }

    public function test_dispatch_total_failure_reports_failure_and_remains_recoverable(): void
    {
        $this->order();
        Bus::shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('private details'));
        $this->artisan('notifications:dispatch', ['--limit' => 1])->expectsOutput('Eventos encontrados: 1; publicados: 0; falhas: 1.')->assertFailed();
        $event = NotificationOutbox::sole();
        $this->assertSame('pending', $event->status);
        $this->assertNull($event->dispatched_at);
        $this->assertSame('queue_dispatch_failed', $event->last_error);
        Bus::shouldReceive('dispatch')->once()->andReturnNull();
        $this->assertSame(['found' => 1, 'published' => 1, 'failed' => 0], app(OutboxDispatcher::class)->dispatchWithResult(1));
    }

    public function test_dispatch_partial_failure_reports_both_counts_and_keeps_failed_event_pending(): void
    {
        $this->order();
        $this->order();
        $calls = 0;
        Bus::shouldReceive('dispatch')->twice()->andReturnUsing(function () use (&$calls) {
            if (++$calls === 2) {
                throw new \RuntimeException('private details');
            }
        });
        $this->artisan('notifications:dispatch')->expectsOutput('Eventos encontrados: 2; publicados: 1; falhas: 1.')->assertFailed();
        $this->assertSame(1, NotificationOutbox::whereNull('dispatched_at')->where('status', 'pending')->where('last_error', 'queue_dispatch_failed')->count());
        $this->assertSame(1, NotificationOutbox::whereNotNull('dispatched_at')->count());
    }

    public function test_dispatch_minimum_limit_does_not_claim_an_entire_batch(): void
    {
        $this->order();
        $this->order();
        Bus::fake();
        $this->assertSame(['found' => 1, 'published' => 1, 'failed' => 0], app(OutboxDispatcher::class)->dispatchWithResult(1));
        $this->assertSame(1, NotificationOutbox::whereNull('dispatched_at')->count());
    }
}
