<?php

namespace Tests\Feature;

use App\Mail\OperationalEventMail;
use App\Models\EmailDelivery;
use App\Models\Equipment;
use App\Models\User;
use App\Services\Auth\PasswordResetRequests;
use App\Services\Email\CommunicationPreferences;
use App\Services\Email\EmailAuthorization;
use App\Services\Email\EmailProcessor;
use App\Services\Email\EmailRecorder;
use App\Services\Email\OperationalMailer;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Team\TeamAssignments;
use App\Services\Team\TeamService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OperationalEmailSecurityTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('SQLite memory required.');
        }
        Artisan::call('migrate:fresh', ['--force' => true]);
        RefreshDatabaseState::$migrated = false;
        config(['operational_email.enabled' => true, 'mail.mailers.operational.host' => 'smtp.example.invalid', 'mail.mailers.operational.scheme' => 'smtp',
            'mail.from.address' => 'sender@example.test']);
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function staffData(User $staff, string $email): array
    {
        return ['name' => $staff->name, 'email' => $email, 'phone' => $staff->phone, 'role' => $staff->role->value,
            'employee_code' => $staff->employee->employee_code, 'status' => 'active', 'is_active' => true, 'confirmed' => true, 'reason' => 'Atualização autorizada'];
    }

    private function order()
    {
        $equipment = Equipment::factory()->create();

        return app(OrderWorkflow::class)->open($this->admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id,
            'reported_problem' => 'Teste isolado', 'service_type' => 'repair', 'priority' => 'normal']);
    }

    private function assign($order, User $tech): EmailDelivery
    {
        $assigned = app(TeamAssignments::class)->assign($order, $this->admin, ['assigned_technician_id' => $tech->id,
            'assignment_version' => $order->fresh()->assignment_version, 'notes' => 'Redistribuição autorizada']);

        return EmailDelivery::where('service_order_id', $order->id)->where('event_type', 'assigned')->where('context->assignment_version', $assigned->assignment_version)->sole();
    }

    public function test_team_edit_invalidates_verification_in_the_same_write_and_does_not_verify_new_address(): void
    {
        $staff = User::factory()->create(['role' => 'attendant', 'email' => 'old@example.test']);
        $this->assertNotNull($staff->email_verified_at);
        $this->actingAs($this->admin)->put(route('admin.team.users.update', $staff), $this->staffData($staff, ' NEW@EXAMPLE.TEST '))->assertSessionHasNoErrors();
        $staff->refresh();
        $this->assertSame('new@example.test', $staff->email);
        $this->assertNull($staff->email_verified_at);
        $this->assertDatabaseHas('users', ['id' => $staff->id, 'email' => 'new@example.test', 'email_verified_at' => null]);
    }

    public static function sameAddresses(): array
    {
        return [['same@example.test'], [' SAME@EXAMPLE.TEST ']];
    }

    #[DataProvider('sameAddresses')]
    public function test_unchanged_normalized_address_preserves_verification(string $address): void
    {
        $staff = User::factory()->create(['role' => 'attendant', 'email' => 'same@example.test']);
        $verifiedAt = $staff->email_verified_at;
        app(TeamService::class)->save($this->admin, $this->staffData($staff, $address), $staff);
        $this->assertTrue($staff->fresh()->email_verified_at->equalTo($verifiedAt));
        $this->assertSame('same@example.test', $staff->fresh()->email);
    }

    public static function modelWritePaths(): array
    {
        return [['update'], ['assignment'], ['quiet']];
    }

    #[DataProvider('modelWritePaths')]
    public function test_other_model_write_paths_also_invalidate_verification(string $path): void
    {
        $user = User::factory()->create(['email' => 'before@example.test']);
        if ($path === 'update') {
            $user->update(['email' => 'after@example.test']);
        } else {
            $user->email = 'after@example.test';
            $path === 'quiet' ? $user->saveQuietly() : $user->save();
        }
        $this->assertSame('after@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_changed_valid_address_cannot_authorize_or_send_a_pending_assignment(): void
    {
        $tech = User::factory()->create(['role' => 'technician', 'email' => 'old-tech@example.test']);
        $order = $this->order();
        $delivery = $this->assign($order, $tech);
        $this->assertNotNull(DB::transaction(fn () => app(EmailAuthorization::class)->resolve($delivery)));
        $tech->update(['email' => 'valid-new-tech@example.test']);
        $this->assertNull(DB::transaction(fn () => app(EmailAuthorization::class)->resolve($delivery)));
        app(EmailProcessor::class)->process($delivery->id);
        $this->assertSame('cancelled', $delivery->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_failed_team_transaction_preserves_original_address_and_verification(): void
    {
        $staff = User::factory()->create(['role' => 'attendant', 'email' => 'before@example.test']);
        $verifiedAt = $staff->email_verified_at;
        DB::unprepared("CREATE TRIGGER reject_email_team_history BEFORE INSERT ON team_histories BEGIN SELECT RAISE(ABORT, 'Forced audit failure'); END");
        try {
            app(TeamService::class)->save($this->admin, $this->staffData($staff, 'after@example.test'), $staff);
            $this->fail('Expected transaction rollback');
        } catch (QueryException) {
            $this->assertSame('before@example.test', $staff->fresh()->email);
            $this->assertTrue($staff->fresh()->email_verified_at->equalTo($verifiedAt));
        } finally {
            DB::unprepared('DROP TRIGGER reject_email_team_history');
        }
    }

    public function test_full_a_b_a_cycle_sends_only_the_current_assignment_and_preserves_history(): void
    {
        $one = User::factory()->create(['role' => 'technician']);
        $two = User::factory()->create(['role' => 'technician']);
        $order = $this->order();
        $first = $this->assign($order, $one);
        $second = $this->assign($order, $two);
        $last = $this->assign($order, $one);
        $this->assertSame([1, 2, 3], [$first->context['assignment_version'], $second->context['assignment_version'], $last->context['assignment_version']]);
        DB::transaction(fn () => app(EmailRecorder::class)->record($order->fresh(), $first->event_key, 'assigned', $last->context));
        $this->assertSame(1, $first->fresh()->context['assignment_version']);
        $this->assertDatabaseCount('email_deliveries', 3);
        $history = $order->assignments()->orderBy('id')->get()->toArray();
        foreach ([$first, $second, $last, $last] as $delivery) {
            app(EmailProcessor::class)->process($delivery->id);
        }
        $this->assertSame(['cancelled', 'cancelled', 'sent'], [$first->fresh()->status, $second->fresh()->status, $last->fresh()->status]);
        Mail::assertSent(OperationalEventMail::class, 1);
        Mail::assertSent(OperationalEventMail::class, fn ($mail) => $mail->hasTo($one->email));
        $this->assertSame($history, $order->assignments()->orderBy('id')->get()->toArray());
        $this->assertSame(1, $order->assignments()->whereNotNull('active_service_order_id')->count());
        $this->assertSame(3, $order->statusHistories()->where('event_type', 'assigned')->count());
    }

    public function test_duplicate_assignment_event_keeps_the_original_version_and_sends_once(): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $order = $this->order();
        $delivery = $this->assign($order, $tech);
        DB::transaction(fn () => app(EmailRecorder::class)->record($order->fresh(), $delivery->event_key, 'assigned', $delivery->context));
        $this->assertDatabaseCount('email_deliveries', 1);
        app(EmailProcessor::class)->process($delivery->id);
        app(EmailProcessor::class)->process($delivery->id);
        Mail::assertSent(OperationalEventMail::class, 1);
    }

    public function test_assignment_change_during_preparation_cancels_the_old_event_even_after_return_to_same_technician(): void
    {
        $one = User::factory()->create(['role' => 'technician']);
        $two = User::factory()->create(['role' => 'technician']);
        $order = $this->order();
        $delivery = $this->assign($order, $one);
        $this->mock(OperationalMailer::class, function ($mailer) use ($order, $one, $two) {
            $mailer->shouldReceive('prepare')->once()->andReturnUsing(function () use ($order, $one, $two) {
                $this->assign($order, $two);
                $this->assign($order, $one);
            });
            $mailer->shouldNotReceive('transmit');
        });
        app(EmailProcessor::class)->process($delivery->id);
        $this->assertSame('cancelled', $delivery->fresh()->status);
        $this->assertSame(3, $order->fresh()->assignment_version);
        Mail::assertNothingSent();
    }

    public function test_rolled_back_assignment_creates_no_email_and_does_not_advance_the_version(): void
    {
        $one = User::factory()->create(['role' => 'technician']);
        $two = User::factory()->create(['role' => 'technician']);
        $order = $this->order();
        $delivery = $this->assign($order, $one);
        DB::beginTransaction();
        $this->assign($order, $two);
        DB::rollBack();
        $this->assertSame(1, $order->fresh()->assignment_version);
        $this->assertSame($one->id, $order->fresh()->assigned_technician_id);
        $this->assertDatabaseCount('email_deliveries', 1);
        $this->assertSame(1, $order->assignments()->count());
        app(EmailProcessor::class)->process($delivery->id);
        Mail::assertSent(OperationalEventMail::class, 1);
    }

    public static function invalidVersions(): array
    {
        return [[null], [0], [-1], ['1'], [true], [1.5], [999]];
    }

    #[DataProvider('invalidVersions')]
    public function test_missing_or_invalid_assignment_version_is_denied($version): void
    {
        $tech = User::factory()->create(['role' => 'technician']);
        $order = $this->order();
        $delivery = $this->assign($order, $tech);
        $context = $delivery->context;
        if ($version === null) {
            unset($context['assignment_version']);
        } else {
            $context['assignment_version'] = $version;
        }
        $delivery->update(['context' => $context]);
        $this->assertNull(DB::transaction(fn () => app(EmailAuthorization::class)->resolve($delivery->fresh())));
        app(EmailProcessor::class)->process($delivery->id);
        $this->assertSame('cancelled', $delivery->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_new_unverified_address_can_still_reset_password_independently_of_operational_preferences(): void
    {
        $staff = User::factory()->create(['role' => 'attendant', 'email' => 'before-reset@example.test']);
        app(TeamService::class)->save($this->admin, $this->staffData($staff, 'after-reset@example.test'), $staff);
        $staff->refresh();
        $this->assertNull($staff->email_verified_at);
        app(CommunicationPreferences::class)->update($staff, $staff, ['operational_email' => false, 'nonessential_email' => false]);
        Notification::fake();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'smtp']);
        $this->assertTrue(app(PasswordResetRequests::class)->request($staff, $this->admin, 'Solicitação autorizada'));
        $token = null;
        Notification::assertSentTo($staff, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        $this->post(route('password.update'), ['email' => $staff->email, 'token' => $token, 'password' => 'NewSecure@Test1234', 'password_confirmation' => 'NewSecure@Test1234'])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('NewSecure@Test1234', $staff->fresh()->password));
        $this->assertNull($staff->fresh()->email_verified_at);
        Mail::assertNothingSent();
    }
}
