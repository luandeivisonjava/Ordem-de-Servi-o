<?php

namespace Tests\Feature;

use App\Jobs\ProcessOperationalEmail;
use App\Mail\OperationalEventMail;
use App\Models\Customer;
use App\Models\EmailDelivery;
use App\Models\EmailDeliveryAttempt;
use App\Models\Equipment;
use App\Models\NotificationOutbox;
use App\Models\User;
use App\Services\Email\CommunicationPreferences;
use App\Services\Email\EmailProcessor;
use App\Services\Email\EmailRecorder;
use App\Services\Email\OperationalMailer;
use App\Services\Notifications\OutboxProcessor;
use App\Services\ServiceOrders\OrderQuotes;
use App\Services\ServiceOrders\OrderWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OperationalEmailTest extends TestCase
{
    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite memory required.');
        }
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->travelTo(now()->startOfSecond());
        RefreshDatabaseState::$migrated = false;
        config(['operational_email.enabled' => true, 'mail.mailers.operational.host' => 'smtp.example.invalid', 'mail.mailers.operational.scheme' => 'smtp',
            'mail.from.address' => 'sender@example.test']);
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->customer = User::factory()->create(['role' => 'customer']);
    }

    private function ready()
    {
        $customer = Customer::factory()->create(['user_id' => $this->customer->id]);
        $equipment = Equipment::factory()->create(['customer_id' => $customer->id]);
        $order = app(OrderWorkflow::class)->open($this->admin, ['customer_id' => $customer->id, 'equipment_id' => $equipment->id,
            'reported_problem' => 'Diagnóstico privado R$ 999,99', 'service_type' => 'repair', 'priority' => 'normal']);
        $order->forceFill(['status' => 'ready_for_delivery'])->save();
        DB::transaction(fn () => app(OrderWorkflow::class)->event($order, $this->admin, null, 'transition', 'Nota confidencial'));

        return $order;
    }

    public function test_commit_creates_independent_delivery_and_fake_send_does_not_mark_internal_notice_read(): void
    {
        $order = $this->ready();
        $delivery = EmailDelivery::sole();
        $this->assertSame($this->customer->id, $delivery->recipient_id);
        $this->assertSame('pending', $delivery->status);
        Mail::assertNothingSent();
        foreach (NotificationOutbox::all() as $internal) {
            app(OutboxProcessor::class)->process($internal->id);
        }
        app(EmailProcessor::class)->process($delivery->id);
        $this->assertSame('sent', $delivery->fresh()->status);
        $this->assertSame('sent', EmailDeliveryAttempt::sole()->status);
        Mail::assertSent(OperationalEventMail::class, fn ($mail) => $mail->hasTo($this->customer->email) && $mail->systemUrl === route('portal.service-orders.show', $order));
        $this->assertNull($this->customer->inbox()->sole()->read_at);
    }

    public function test_business_rollback_removes_email_event_as_well_as_internal_event(): void
    {
        DB::beginTransaction();
        $this->ready();
        $this->assertDatabaseCount('email_deliveries', 1);
        DB::rollBack();
        $this->assertDatabaseCount('email_deliveries', 0);
        $this->assertDatabaseCount('notification_outbox', 0);
        Mail::assertNothingSent();
    }

    public function test_duplicate_event_and_duplicate_job_do_not_send_twice(): void
    {
        $order = $this->ready();
        $delivery = EmailDelivery::sole();
        DB::transaction(fn () => app(EmailRecorder::class)->record($order, $delivery->event_key, 'ready_for_delivery', $delivery->context));
        $this->assertDatabaseCount('email_deliveries', 1);
        app(EmailProcessor::class)->process($delivery->id);
        app(EmailProcessor::class)->process($delivery->id);
        Mail::assertSent(OperationalEventMail::class, 1);
        $this->assertDatabaseCount('email_delivery_attempts', 1);
    }

    public static function invalidRecipients(): array
    {
        return [['invalid_email'], ['unverified'], ['inactive'], ['opt_out'], ['other_customer'], ['role_changed'], ['obsolete']];
    }

    #[DataProvider('invalidRecipients')]
    public function test_ineligible_recipients_are_cancelled_without_transmission(string $case): void
    {
        $order = $this->ready();
        match ($case) {
            'invalid_email' => $this->customer->forceFill(['email' => 'invalid'])->save(),
            'unverified' => $this->customer->forceFill(['email_verified_at' => null])->save(),
            'inactive' => $this->customer->forceFill(['is_active' => false])->save(),
            'opt_out' => app(CommunicationPreferences::class)->update($this->customer, $this->customer, ['operational_email' => false, 'nonessential_email' => false]),
            'other_customer' => $order->forceFill(['customer_id' => Customer::factory()->create()->id])->save(),
            'role_changed' => $this->customer->forceFill(['role' => 'technician'])->save(),
            'obsolete' => $order->forceFill(['status' => 'delivered'])->save(),
        };
        app(EmailProcessor::class)->process(EmailDelivery::sole()->id);
        $this->assertSame('cancelled', EmailDelivery::sole()->status);
        Mail::assertNothingSent();
    }

    public function test_smtp_failure_does_not_prevent_internal_delivery_and_is_sanitized(): void
    {
        Log::spy();
        $this->ready();
        $this->mock(OperationalMailer::class, function ($mock) {
            $mock->shouldReceive('prepare')->once();
            $mock->shouldReceive('transmit')->once()->andThrow(new \RuntimeException('password recipient amount secret'));
        });
        $delivery = EmailDelivery::sole();
        app(EmailProcessor::class)->process($delivery->id);
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertSame('smtp_outcome_unknown', $delivery->fresh()->last_error);
        $this->assertSame('unknown', EmailDeliveryAttempt::sole()->status);
        foreach (NotificationOutbox::all() as $internal) {
            app(OutboxProcessor::class)->process($internal->id);
        }
        $this->assertSame(1, $this->customer->inbox()->count());
        Log::shouldHaveReceived('warning')->with('Operational email attempt failed.', ['delivery_id' => $delivery->id, 'reason' => 'smtp_outcome_unknown']);
        $this->assertStringNotContainsString('secret', $delivery->fresh()->toJson().EmailDeliveryAttempt::sole()->toJson());
    }

    public function test_pretransmission_failures_retry_with_backoff_and_attempt_budget(): void
    {
        $this->ready();
        config(['operational_email.max_attempts' => 2, 'operational_email.backoff' => [30, 120]]);
        $this->mock(OperationalMailer::class)->shouldReceive('prepare')->twice()->andThrow(new \RuntimeException('private connection details'));
        $delivery = EmailDelivery::sole();
        $processor = app(EmailProcessor::class);
        $processor->process($delivery->id);
        $this->assertSame('pending', $delivery->fresh()->status);
        $this->assertSame(30.0, now()->diffInSeconds($delivery->fresh()->available_at, false));
        $processor->process($delivery->id);
        $this->assertSame(1, $delivery->fresh()->attempts);
        $this->travel(31)->seconds();
        $processor->process($delivery->id);
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertSame(2, $delivery->fresh()->total_attempts);
        $this->assertDatabaseCount('email_delivery_attempts', 2);
        Mail::assertNothingSent();
    }

    public function test_active_lease_cannot_be_stolen_and_abandoned_preparation_is_recovered(): void
    {
        $this->ready();
        $delivery = EmailDelivery::sole();
        $processor = app(EmailProcessor::class);
        $this->assertNotNull($processor->claim($delivery->id));
        $this->assertNull($processor->claim($delivery->id));
        $this->travel(181)->seconds();
        $processor->process($delivery->id);
        $this->assertSame('sent', $delivery->fresh()->status);
        $this->assertSame(['abandoned', 'sent'], $delivery->deliveryAttempts()->orderBy('number')->pluck('status')->all());
        Mail::assertSent(OperationalEventMail::class, 1);
    }

    public function test_interrupted_smtp_is_never_automatically_retransmitted(): void
    {
        $this->ready();
        $delivery = EmailDelivery::sole();
        app(EmailProcessor::class)->claim($delivery->id);
        $delivery->update(['transmitting_at' => now()]);
        $this->travel(181)->seconds();
        $this->artisan('emails:dispatch', ['--recover-only' => true])->assertSuccessful();
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertSame('smtp_outcome_unknown', $delivery->fresh()->last_error);
        app(EmailProcessor::class)->process($delivery->id);
        Mail::assertNothingSent();
        $this->artisan('emails:retry', ['id' => $delivery->id, '--actor' => $this->admin->id, '--confirm' => true])->assertFailed();
        $this->artisan('emails:retry', ['id' => $delivery->id, '--actor' => $this->admin->id, '--confirm' => true, '--acknowledge-duplicate-risk' => true])->assertSuccessful();
        $this->assertDatabaseHas('email_delivery_actions', ['email_delivery_id' => $delivery->id, 'actor_id' => $this->admin->id, 'duplicate_risk_acknowledged' => true]);
    }

    public function test_retry_requires_active_admin_failed_state_and_preserves_attempt_history(): void
    {
        $this->ready();
        $delivery = EmailDelivery::sole();
        $delivery->update(['status' => 'failed', 'attempts' => 5, 'total_attempts' => 5, 'last_error' => 'preparation_failed']);
        $this->artisan('emails:retry', ['id' => $delivery->id, '--actor' => $this->customer->id, '--confirm' => true])->assertFailed();
        $this->artisan('emails:retry', ['id' => $delivery->id, '--actor' => $this->admin->id])->assertFailed();
        $this->admin->forceFill(['is_active' => false])->save();
        $this->artisan('emails:retry', ['id' => $delivery->id, '--actor' => $this->admin->id, '--confirm' => true])->assertFailed();
        $this->admin->forceFill(['is_active' => true])->save();
        $this->artisan('emails:retry', ['id' => $delivery->id, '--actor' => $this->admin->id, '--confirm' => true])->assertSuccessful();
        $this->assertSame(5, $delivery->fresh()->total_attempts);
        $this->assertSame(0, $delivery->fresh()->attempts);
        $this->assertSame(1, $delivery->fresh()->retry_count);
        app(EmailProcessor::class)->process($delivery->id);
        $this->artisan('emails:retry', ['id' => $delivery->id, '--actor' => $this->admin->id, '--confirm' => true])->assertFailed();
    }

    public function test_templates_are_minimal_and_link_requires_authentication_and_ownership(): void
    {
        $order = $this->ready();
        $delivery = EmailDelivery::sole();
        app(EmailProcessor::class)->process($delivery->id);
        Mail::assertSent(OperationalEventMail::class, function ($mail) {
            $html = $mail->render();
            $this->assertStringContainsString('Controle de Serviços', $html);
            $this->assertStringNotContainsString('999,99', $html);
            $this->assertStringNotContainsString('Diagnóstico privado', $html);
            $this->assertStringNotContainsString('Nota confidencial', $html);
            $this->assertStringNotContainsString('token=', $html);
            $this->assertSame([], $mail->attachments);

            return true;
        });
        $this->get(route('portal.service-orders.show', $order))->assertRedirect('/login');
        $foreign = User::factory()->create(['role' => 'customer']);
        $this->actingAs($foreign)->get(route('portal.service-orders.show', $order))->assertForbidden();
    }

    public function test_queue_dispatch_is_async_and_a_real_worker_uses_fake_mail(): void
    {
        $this->ready();
        $this->artisan('emails:dispatch', ['--limit' => 1])->assertSuccessful();
        $this->assertDatabaseCount('jobs', 1);
        Mail::assertNothingSent();
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'emails', '--once' => true, '--stop-when-empty' => true])->assertSuccessful();
        $this->assertSame('sent', EmailDelivery::sole()->status);
        Mail::assertSent(OperationalEventMail::class, 1);
    }

    public function test_disabled_channel_and_unsafe_transport_do_not_send_or_affect_internal_queue(): void
    {
        $this->ready();
        config(['operational_email.enabled' => false]);
        $this->artisan('emails:dispatch')->assertSuccessful();
        app(EmailProcessor::class)->process(EmailDelivery::sole()->id);
        $this->assertSame('pending', EmailDelivery::sole()->status);
        config(['operational_email.enabled' => true, 'mail.mailers.operational.transport' => 'log']);
        app(EmailProcessor::class)->process(EmailDelivery::sole()->id);
        $this->assertSame('preparation_failed', EmailDelivery::sole()->last_error);
        Mail::assertNothingSent();
    }

    public function test_preferences_are_individual_and_no_nonessential_consent_or_reset_configuration_is_changed(): void
    {
        $service = app(CommunicationPreferences::class);
        $reset = config('mail.mailers.password_reset');
        $this->assertTrue($service->operationalAllowed($this->customer));
        $this->assertFalse($service->nonessentialAllowed($this->customer));
        $service->update($this->customer, $this->customer, ['operational_email' => false, 'nonessential_email' => false]);
        $this->assertFalse($service->operationalAllowed($this->customer));
        $this->assertTrue($service->operationalAllowed($this->admin));
        $this->assertSame($reset, config('mail.mailers.password_reset'));
        $this->expectException(HttpException::class);
        $service->update($this->customer, $this->admin, ['operational_email' => false, 'nonessential_email' => false]);
    }

    public function test_queue_failure_is_recoverable_and_status_limit_validation_is_safe(): void
    {
        $this->ready();
        Bus::shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('private details'));
        $this->artisan('emails:dispatch')->assertFailed();
        $this->assertSame('queue_dispatch_failed', EmailDelivery::sole()->last_error);
        $this->assertNull(EmailDelivery::sole()->dispatched_at);
        $this->artisan('emails:dispatch', ['--limit' => 0])->assertFailed();
        $this->artisan('emails:status', ['--failed' => true])->expectsOutput('pending: 1')->assertSuccessful();
    }

    public static function quoteDecisions(): array
    {
        return [['approved'], ['rejected']];
    }

    #[DataProvider('quoteDecisions')]
    public function test_real_quote_workflow_emails_customer_including_the_author_of_the_decision(string $decision): void
    {
        $order = $this->ready();
        EmailDelivery::query()->delete();
        $order->forceFill(['status' => 'under_evaluation'])->save();
        app(OrderWorkflow::class)->assess($order, $this->admin, ['identified_problem' => 'Private fault', 'diagnosis' => 'Private diagnosis', 'recommended_services' => 'Repair']);
        $quotes = app(OrderQuotes::class);
        $quotes->prepare($order, $this->admin, ['items' => [['item_type' => 'service', 'description' => 'Private repair', 'quantity' => 1, 'unit_price' => '10.00']]]);
        $prepared = EmailDelivery::sole();
        app(EmailProcessor::class)->process($prepared->id);
        $quotes->decide($order, $this->customer, ['quote_id' => $order->quotes()->latest('version')->value('id'), 'decision' => $decision, 'notes' => 'Private decision']);
        $confirmation = EmailDelivery::where('event_type', 'quote_'.$decision)->sole();
        app(EmailProcessor::class)->process($confirmation->id);
        Mail::assertSent(OperationalEventMail::class, 2);
        $this->assertSame($this->customer->id, $confirmation->recipient_id);
        $this->assertSame('sent', $confirmation->fresh()->status);
    }

    public function test_current_technician_receives_assignment_but_reassignment_revokes_old_email(): void
    {
        $order = $this->ready();
        EmailDelivery::query()->delete();
        $tech = User::factory()->create(['role' => 'technician']);
        $order->forceFill(['assigned_technician_id' => $tech->id, 'assignment_version' => 1])->save();
        DB::transaction(fn () => app(OrderWorkflow::class)->event($order, $this->admin, null, 'assigned'));
        $delivery = EmailDelivery::sole();
        app(EmailProcessor::class)->process($delivery->id);
        Mail::assertSent(OperationalEventMail::class, fn ($mail) => $mail->hasTo($tech->email));
        DB::transaction(fn () => app(OrderWorkflow::class)->event($order, $this->admin, null, 'assigned'));
        $old = EmailDelivery::where('status', 'pending')->sole();
        $order->forceFill(['assigned_technician_id' => User::factory()->create(['role' => 'technician'])->id])->save();
        app(EmailProcessor::class)->process($old->id);
        $this->assertSame('cancelled', $old->fresh()->status);
        Mail::assertSent(OperationalEventMail::class, 1);
    }

    public function test_overdue_observer_uses_existing_open_order_rule_and_deduplicates_each_deadline(): void
    {
        $order = $this->ready();
        EmailDelivery::query()->delete();
        $tech = User::factory()->create(['role' => 'technician']);
        $order->forceFill(['status' => 'in_progress', 'assigned_technician_id' => $tech->id, 'estimated_completion_at' => now()->subHour()])->save();
        $this->artisan('emails:scan-overdue')->assertSuccessful();
        $this->artisan('emails:scan-overdue')->assertSuccessful();
        $delivery = EmailDelivery::sole();
        $this->assertSame('order_overdue', $delivery->event_type);
        $this->assertSame($tech->id, $delivery->recipient_id);
        $order->forceFill(['status' => 'completed'])->save();
        app(EmailProcessor::class)->process($delivery->id);
        $this->assertSame('cancelled', $delivery->fresh()->status);
        $this->artisan('emails:scan-overdue')->assertSuccessful();
        $this->assertDatabaseCount('email_deliveries', 1);
        Mail::assertNothingSent();
    }

    public function test_database_failure_after_transport_acceptance_requires_review_without_automatic_resend(): void
    {
        $this->ready();
        $delivery = EmailDelivery::sole();
        $failedOnce = false;
        EmailDelivery::updating(function ($row) use (&$failedOnce) {
            if ($row->status === 'sent' && ! $failedOnce) {
                $failedOnce = true;
                throw new \RuntimeException('Simulated persistence interruption');
            }
        });
        app(EmailProcessor::class)->process($delivery->id);
        Mail::assertSent(OperationalEventMail::class, 1);
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertSame('smtp_outcome_unknown', $delivery->fresh()->last_error);
        app(EmailProcessor::class)->process($delivery->id);
        Mail::assertSent(OperationalEventMail::class, 1);
    }

    public function test_old_worker_cannot_transmit_after_another_process_replaces_its_lease(): void
    {
        $this->ready();
        $delivery = EmailDelivery::sole();
        $this->mock(OperationalMailer::class, function ($mock) use ($delivery) {
            $mock->shouldReceive('prepare')->once()->andReturnUsing(fn () => $delivery->update(['lease_token' => (string) Str::uuid()]));
            $mock->shouldNotReceive('transmit');
        });
        app(EmailProcessor::class)->process($delivery->id);
        Mail::assertNothingSent();
    }

    public function test_recorder_ignores_unselected_events_and_refuses_nontransactional_publication(): void
    {
        $order = $this->ready();
        EmailDelivery::query()->delete();
        foreach (['opened', 'work_logged', 'quality_checked', 'stock_movement'] as $event) {
            app(EmailRecorder::class)->order($order, $event, 999);
        }
        $this->assertDatabaseCount('email_deliveries', 0);
        $this->expectException(\LogicException::class);
        app(EmailRecorder::class)->record($order, 'nontransactional', 'ready_for_delivery', ['customer_id' => $order->customer_id]);
    }

    public function test_recovery_only_can_resolve_unknown_leases_while_the_channel_is_disabled(): void
    {
        $this->ready();
        $delivery = EmailDelivery::sole();
        app(EmailProcessor::class)->claim($delivery->id);
        $delivery->update(['transmitting_at' => now()]);
        $this->travel(181)->seconds();
        config(['operational_email.enabled' => false]);
        $this->artisan('emails:dispatch', ['--recover-only' => true])->assertSuccessful();
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
        Mail::assertNothingSent();
    }

    public function test_processing_cannot_transmit_from_a_business_transaction(): void
    {
        $this->ready();
        $delivery = EmailDelivery::sole();
        DB::beginTransaction();
        try {
            app(EmailProcessor::class)->process($delivery->id);
            $this->fail('Transaction guard missing');
        } catch (\LogicException) {
            Mail::assertNothingSent();
            $this->assertSame('pending', $delivery->fresh()->status);
        } finally {
            DB::rollBack();
        }
    }

    public function test_job_sanitizes_unexpected_failures_without_logging_exception_details(): void
    {
        Log::spy();
        $id = (string) Str::uuid();
        $processor = \Mockery::mock(EmailProcessor::class);
        $processor->shouldReceive('process')->once()->with($id)->andThrow(new \RuntimeException('private SQL credentials'));
        (new ProcessOperationalEmail($id))->handle($processor);
        Log::shouldHaveReceived('warning')->once()->with('Operational email processing unavailable.', ['delivery_id' => $id, 'reason' => 'processing_unavailable']);
    }

    public function test_isolated_mime_transport_contains_html_plain_text_and_stable_message_id(): void
    {
        $id = (string) Str::uuid();
        $transport = new ArrayTransport;
        $mailer = new Mailer('isolated-mime', app('view'), $transport, app('events'));
        $mailer->alwaysFrom('sender@example.test', 'Controle de Serviços');
        $mail = (new OperationalEventMail($id, 'quote_prepared', 'https://service.example.test/portal/service-orders/1'))->to('recipient@example.test');
        $sent = $mailer->send($mail);
        $message = $sent->getSymfonySentMessage()->getOriginalMessage();
        $this->assertSame('operational-'.$id.'@service.example.test', $message->getHeaders()->get('Message-ID')->getId());
        $this->assertStringContainsString('Orçamento disponível para aprovação', $message->getHtmlBody());
        $this->assertStringContainsString('Acessar o sistema:', $message->getTextBody());
        $this->assertStringNotContainsString('token=', $message->toString());
        $this->assertCount(1, $transport->messages());
    }
}
