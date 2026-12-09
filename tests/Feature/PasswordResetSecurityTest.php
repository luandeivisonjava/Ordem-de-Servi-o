<?php

namespace Tests\Feature;

use App\Models\TeamHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\LogTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

class PasswordResetSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $target;

    private object $delivery;

    private AbstractLogger $logger;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Memory-only test.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->target = User::factory()->create(['role' => 'attendant']);
        $this->actingAs($this->admin);
        $this->logger = new class extends AbstractLogger
        {
            public array $entries = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->entries[] = [$level, (string) $message, $context];
            }
        };
        Log::swap($this->logger);
        $this->delivery = (object) ['accepted' => [], 'attempts' => 0];
        $delivery = $this->delivery;
        Mail::extend('smtp', fn ($config) => new class($delivery, ($config['host'] ?? '') === 'failure.test') implements TransportInterface
        {
            public function __construct(private object $delivery, private bool $fail) {}

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                $this->delivery->attempts++;
                if ($this->fail) {
                    throw new TransportException('Sensitive transport failure: '.$message->toString());
                }
                $this->delivery->accepted[] = $message->toString();

                return new SentMessage($message, $envelope ?? Envelope::create($message));
            }

            public function __toString(): string
            {
                return 'controlled-smtp';
            }
        });
        config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => 'success.test'],
            'mail.mailers.backup' => ['transport' => 'smtp', 'host' => 'success.test'], 'mail.mailers.failure' => ['transport' => 'smtp', 'host' => 'failure.test']]);
    }

    private function requestReset()
    {
        return $this->post(route('admin.team.users.reset', $this->target), ['confirmed' => true, 'reason' => 'Solicitação autorizada de teste']);
    }

    private function token(): string
    {
        $body = quoted_printable_decode(implode("\n", $this->delivery->accepted));
        preg_match('~/reset-password/([a-zA-Z0-9]+)~', $body, $match);
        $this->assertTrue(isset($match[1]), 'Expected a controlled delivery, never print its contents.');

        return $match[1];
    }

    private function assertNoSecrets(): void
    {
        $logs = json_encode($this->logger->entries);
        $audit = TeamHistory::where('user_id', $this->target->id)->get()->toJson();
        $this->assertFalse(str_contains($logs, '/reset-password/'));
        $this->assertFalse(str_contains($logs, 'Sensitive transport failure:'));
        $this->assertFalse(str_contains($audit, '/reset-password/'));
        if ($this->delivery->accepted !== []) {
            $token = $this->token();
            $this->assertFalse(str_contains($logs, $token));
            $this->assertFalse(str_contains($audit, $token));
        }
    }

    public static function insecureGraphs(): array
    {
        return [
            'direct log' => ['log', ['log' => ['transport' => 'log']]],
            'log alias' => ['business', ['business' => ['transport' => 'log']]],
            'array' => ['archive', ['archive' => ['transport' => 'array']]],
            'smtp failover log' => ['chain', ['chain' => ['transport' => 'failover', 'mailers' => ['failure', 'log']], 'log' => ['transport' => 'log']]],
            'nested failover' => ['outer', ['outer' => ['transport' => 'failover', 'mailers' => ['smtp', 'inner']], 'inner' => ['transport' => 'failover', 'mailers' => ['log']], 'log' => ['transport' => 'log']]],
            'roundrobin log' => ['rotation', ['rotation' => ['transport' => 'roundrobin', 'mailers' => ['smtp', 'log']], 'log' => ['transport' => 'log']]],
            'nested rotation' => ['outer', ['outer' => ['transport' => 'failover', 'mailers' => ['inner']], 'inner' => ['transport' => 'roundrobin', 'mailers' => ['smtp', 'log']], 'log' => ['transport' => 'log']]],
            'cycle' => ['cycle', ['cycle' => ['transport' => 'failover', 'mailers' => ['cycle']]]],
            'missing child' => ['chain', ['chain' => ['transport' => 'failover', 'mailers' => ['missing']]]],
            'empty graph' => ['chain', ['chain' => ['transport' => 'failover', 'mailers' => []]]],
            'unknown transport' => ['future', ['future' => ['transport' => 'unreviewed_driver']]],
            'URL override' => ['override', ['override' => ['transport' => 'smtp', 'url' => 'log://localhost']]],
            'reserved tampering' => ['smtp', ['password_reset' => ['transport' => 'log']]],
        ];
    }

    #[DataProvider('insecureGraphs')]
    public function test_insecure_or_invalid_graph_is_blocked_before_token_or_delivery(string $default, array $mailers): void
    {
        config(['mail.default' => $default]);
        foreach ($mailers as $name => $config) {
            config(['mail.mailers.'.$name => $config]);
        }
        $this->requestReset()->assertSessionHasErrors();
        $this->assertSame(0, $this->delivery->attempts);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertSame(0, TeamHistory::count());
        $this->assertNoSecrets();
    }

    public function test_secure_smtp_records_requested_then_sent_and_uses_standard_token(): void
    {
        $this->requestReset()->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(['password_reset_requested', 'password_reset_sent'], TeamHistory::orderBy('id')->pluck('event')->all());
        $rows = TeamHistory::orderBy('id')->get();
        $this->assertSame($rows[0]->snapshot['request_id'], $rows[1]->snapshot['request_id']);
        $this->assertSame($this->admin->id, $rows[0]->performed_by);
        $this->assertTrue(Password::tokenExists($this->target, $this->token()));
        $this->assertNoSecrets();
    }

    public function test_secure_nested_failover_and_roundrobin_do_not_log_transport_exceptions(): void
    {
        config(['mail.default' => 'outer', 'mail.mailers.outer' => ['transport' => 'failover', 'mailers' => ['failure', 'rotation']],
            'mail.mailers.rotation' => ['transport' => 'roundrobin', 'mailers' => ['smtp', 'backup']]]);
        $this->requestReset()->assertSessionHasNoErrors();
        $this->assertSame(2, $this->delivery->attempts);
        $this->assertTrue(Password::tokenExists($this->target, $this->token()));
        $this->assertNoSecrets();
    }

    public function test_dedicated_source_preserves_default_failover_for_other_modules(): void
    {
        config(['mail.default' => 'failover', 'mail.mailers.failover' => ['transport' => 'failover', 'mailers' => ['failure', 'log']],
            'mail.mailers.log' => ['transport' => 'log'], 'mail.password_reset_source' => 'smtp']);
        $this->requestReset()->assertSessionHasNoErrors();
        $this->assertSame(['failure', 'log'], config('mail.mailers.failover.mailers'));
        $this->assertSame('failover', config('mail.default'));
        $this->assertSame(1, $this->delivery->attempts);
        $this->assertNoSecrets();
    }

    public function test_initial_audit_failure_prevents_token_and_notification(): void
    {
        DB::unprepared("CREATE TRIGGER fail_reset_intent BEFORE INSERT ON team_histories BEGIN SELECT RAISE(ABORT, 'Controlled audit failure'); END");
        $this->requestReset()->assertSessionHasErrors();
        $this->assertSame(0, $this->delivery->attempts);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertNoSecrets();
    }

    public function test_delivery_failure_keeps_intent_records_failure_and_invalidates_token(): void
    {
        config(['mail.default' => 'failure']);
        $this->requestReset()->assertSessionHasErrors()->assertSessionMissing('status');
        $this->assertSame(['password_reset_requested', 'password_reset_failed'], TeamHistory::orderBy('id')->pluck('event')->all());
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertTrue(TeamHistory::latest('id')->first()->snapshot['token_invalidated']);
        $this->assertNoSecrets();
    }

    public function test_success_result_audit_failure_does_not_claim_success_and_invalidates_delivered_link(): void
    {
        DB::unprepared("CREATE TRIGGER fail_reset_result BEFORE INSERT ON team_histories WHEN NEW.event='password_reset_sent' BEGIN SELECT RAISE(ABORT, 'Controlled result failure'); END");
        $this->requestReset()->assertSessionHasErrors()->assertSessionMissing('status');
        $this->assertSame(['password_reset_requested', 'password_reset_failed'], TeamHistory::orderBy('id')->pluck('event')->all());
        $this->assertSame('accepted_but_result_failed', TeamHistory::latest('id')->first()->snapshot['delivery']);
        $this->assertFalse(Password::tokenExists($this->target, $this->token()));
        $this->assertNoSecrets();
    }

    public function test_unavailable_result_audits_keep_initial_event_and_safe_diagnostic(): void
    {
        DB::unprepared("CREATE TRIGGER fail_all_reset_results BEFORE INSERT ON team_histories WHEN NEW.event IN ('password_reset_sent','password_reset_failed') BEGIN SELECT RAISE(ABORT, 'Controlled result failure'); END");
        $this->requestReset()->assertSessionHasErrors()->assertSessionMissing('status');
        $this->assertSame(['password_reset_requested'], TeamHistory::pluck('event')->all());
        $this->assertFalse(Password::tokenExists($this->target, $this->token()));
        $this->assertTrue(in_array('result_audit_unavailable', array_column(array_column($this->logger->entries, 2), 'state'), true));
        $this->assertNoSecrets();
    }

    public function test_public_response_is_generic_for_success_unknown_throttle_and_failure(): void
    {
        $this->post(route('logout'));
        $this->post(route('password.email'), ['email' => $this->target->email])->assertSessionHas('status');
        $message = session('status');
        $this->post(route('password.email'), ['email' => 'unknown@example.test'])->assertSessionHas('status', $message);
        $this->post(route('password.email'), ['email' => $this->target->email])->assertSessionHas('status', $message);
        $this->travel(61)->seconds();
        config(['mail.default' => 'failure']);
        $this->post(route('password.email'), ['email' => $this->target->email])->assertSessionHas('status', $message);
        $this->assertSame(1, DB::table('password_reset_tokens')->count());
        $this->assertTrue(Password::tokenExists($this->target, $this->token()), 'A failed request must not erase an older legitimate link.');
        $this->assertNoSecrets();
        $this->travelBack();
    }

    public function test_runtime_log_transport_disguised_as_smtp_is_rejected(): void
    {
        Mail::extend('smtp', fn () => new LogTransport($this->logger));
        $this->requestReset()->assertSessionHasErrors()->assertSessionMissing('status');
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertSame(['password_reset_requested', 'password_reset_failed'], TeamHistory::orderBy('id')->pluck('event')->all());
        $this->assertNoSecrets();
    }

    public function test_configuration_is_revalidated_after_a_dedicated_mailer_was_cached(): void
    {
        $this->requestReset()->assertSessionHasNoErrors();
        $hash = DB::table('password_reset_tokens')->value('token');
        config(['mail.mailers.smtp.transport' => 'log']);
        $this->requestReset()->assertSessionHasErrors();
        $this->assertSame(1, $this->delivery->attempts);
        $this->assertSame($hash, DB::table('password_reset_tokens')->value('token'));
        $this->assertNoSecrets();
    }

    public function test_public_initial_audit_failure_does_not_reveal_user_existence(): void
    {
        $this->post(route('logout'));
        DB::unprepared("CREATE TRIGGER fail_public_reset_intent BEFORE INSERT ON team_histories BEGIN SELECT RAISE(ABORT, 'Controlled audit failure'); END");
        $this->post(route('password.email'), ['email' => $this->target->email])->assertSessionHas('status');
        $message = session('status');
        $this->post(route('password.email'), ['email' => 'missing@example.test'])->assertSessionHas('status', $message);
        $this->assertSame(0, $this->delivery->attempts);
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertNoSecrets();
    }
}
