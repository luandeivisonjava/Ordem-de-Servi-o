<?php

// Explicit opt-in only. Never loads the project's .env or connects to its databases.
use App\Mail\OperationalEventMail;
use App\Models\Customer;
use App\Models\EmailDelivery;
use App\Models\Equipment;
use App\Models\User;
use App\Services\Email\EmailAuthorization;
use App\Services\Email\EmailProcessor;
use App\Services\Email\EmailRecorder;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Team\TeamAssignments;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

if (! in_array($argv[1] ?? '', ['--run-isolated', '--worker'], true)) {
    exit(2);
}
$file = realpath($argv[2] ?? '');
if (! $file || ! is_file($file)) {
    exit(2);
}
$cfg = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
if (! preg_match('/^outbox_audit_[a-f0-9]{12}$/D', $cfg['database'] ?? '') || ($cfg['host'] ?? '') !== '127.0.0.1'
    || (int) ($cfg['port'] ?? 0) === 3306 || ($cfg['user'] ?? '') !== 'outbox_audit') {
    exit(2);
}
$directory = dirname($file);
foreach (['APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_CONFIG_CACHE' => $directory.'/no-config.php', 'LARAVEL_STORAGE_PATH' => $directory.'/storage',
    'DB_CONNECTION' => 'mysql', 'DB_HOST' => $cfg['host'], 'DB_PORT' => (string) $cfg['port'], 'DB_DATABASE' => $cfg['database'], 'DB_USERNAME' => $cfg['user'], 'DB_PASSWORD' => $cfg['password'], 'DB_URL' => '',
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'database', 'LOG_CHANNEL' => 'stderr', 'MAIL_MAILER' => 'array'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->useEnvironmentPath($directory)->loadEnvironmentFrom('isolated-only.env');
$app->make(Kernel::class)->bootstrap();
config(['operational_email.enabled' => true, 'mail.mailers.operational.host' => 'smtp.example.invalid', 'mail.mailers.operational.scheme' => 'smtp', 'mail.from.address' => 'sender@example.test']);
Mail::fake(); // Every worker fakes mail before any processing. No SMTP or other external transport.
$assert = function (bool $condition, string $check): void {
    if (! $condition) {
        throw new RuntimeException($check);
    }
};
try {
    $db = DB::connection();
    $assert($db->getDatabaseName() === $cfg['database'], 'Dedicated database required');
    $server = $db->selectOne('SELECT VERSION() AS version, @@version_comment AS vendor');
    $assert($server->version === '8.4.11' && str_contains($server->vendor, 'MySQL'), 'MySQL Community 8.4.11 required');
    $db->statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $assert($db->selectOne('SELECT @@transaction_isolation AS level')->level === 'REPEATABLE-READ', 'Repeatable read required');
    if ($argv[1] === '--worker') {
        $name = $argv[4] ?? '';
        $assert(in_array($name, ['one', 'two'], true), 'Invalid worker name');
        $connection = $db->selectOne('SELECT CONNECTION_ID() AS id')->id;
        file_put_contents($directory.'/email-'.$name.'.ready', (string) $connection);
        $start = microtime(true);
        while (! is_file($directory.'/email.go')) {
            if (microtime(true) - $start > 15) {
                throw new RuntimeException('Worker barrier timeout');
            }
            usleep(20000);
        }
        app(EmailProcessor::class)->process($argv[3]);
        echo json_encode(['connection' => $connection, 'messages' => Mail::sent(OperationalEventMail::class)->count()]);
        exit(0);
    }
    $assert(Artisan::call('migrate', ['--force' => true]) === 0, 'Isolated migrations failed');
    $admin = User::factory()->create(['role' => 'admin']);
    $customerUser = User::factory()->create(['role' => 'customer']);
    $customer = Customer::factory()->create(['user_id' => $customerUser->id]);
    $equipment = Equipment::factory()->create(['customer_id' => $customer->id]);
    $order = app(OrderWorkflow::class)->open($admin, ['customer_id' => $customer->id, 'equipment_id' => $equipment->id,
        'reported_problem' => 'Isolated', 'service_type' => 'repair', 'priority' => 'normal']);
    $order->forceFill(['status' => 'ready_for_delivery'])->save();
    DB::beginTransaction();
    app(EmailRecorder::class)->record($order, 'isolated-rollback', 'ready_for_delivery', ['customer_id' => $customer->id]);
    DB::rollBack();
    $assert(! EmailDelivery::where('event_key', 'isolated-rollback')->exists(), 'Rollback left email event');
    DB::transaction(fn () => app(OrderWorkflow::class)->event($order, $admin, null, 'transition'));
    $event = EmailDelivery::where('service_order_id', $order->id)->sole();
    DB::transaction(fn () => app(EmailRecorder::class)->record($order, $event->event_key, 'ready_for_delivery', $event->context));
    $assert(EmailDelivery::where('service_order_id', $order->id)->count() === 1, 'Producer duplicate event');
    $workers = [];
    foreach (['one', 'two'] as $name) {
        $p = new Process([PHP_BINARY, __FILE__, '--worker', $file, $event->id, $name]);
        $p->setTimeout(30);
        $p->start();
        $workers[] = $p;
    }
    $start = microtime(true);
    while (! is_file($directory.'/email-one.ready') || ! is_file($directory.'/email-two.ready')) {
        if (microtime(true) - $start > 15) {
            throw new RuntimeException('Workers unavailable');
        }
        usleep(20000);
    }
    touch($directory.'/email.go');
    $connections = [];
    $messages = 0;
    foreach ($workers as $worker) {
        $worker->wait();
        $assert($worker->isSuccessful(), 'Worker failed');
        $result = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $connections[] = $result['connection'];
        $messages += $result['messages'];
    }
    $assert(count(array_unique($connections)) === 2 && $messages === 1, 'Concurrent workers duplicated or lost send');
    $assert($event->fresh()->status === 'sent' && $event->fresh()->total_attempts === 1 && $event->deliveryAttempts()->count() === 1, 'Attempt fencing failed');
    app(EmailProcessor::class)->process($event->id);
    $assert(Mail::sent(OperationalEventMail::class)->count() === 0, 'Replay resent mail');
    DB::transaction(fn () => app(EmailRecorder::class)->record($order, 'abandoned-email', 'ready_for_delivery', ['customer_id' => $customer->id]));
    $abandoned = EmailDelivery::where('event_key', 'abandoned-email')->sole();
    $processor = app(EmailProcessor::class);
    $assert($processor->claim($abandoned->id) !== null && $processor->claim($abandoned->id) === null, 'Active lease stolen');
    $abandoned->update(['locked_until' => now()->subSecond()]);
    $processor->process($abandoned->id);
    $assert($abandoned->fresh()->status === 'sent' && $abandoned->deliveryAttempts()->count() === 2, 'Abandoned preparation not recovered');
    DB::transaction(fn () => app(EmailRecorder::class)->record($order, 'unknown-email', 'ready_for_delivery', ['customer_id' => $customer->id]));
    $unknown = EmailDelivery::where('event_key', 'unknown-email')->sole();
    $processor->claim($unknown->id);
    $unknown->update(['locked_until' => now()->subSecond(), 'transmitting_at' => now()->subMinute()]);
    $processor->process($unknown->id);
    $assert($unknown->fresh()->status === 'failed' && $unknown->fresh()->last_error === 'smtp_outcome_unknown', 'Unknown SMTP handoff retried automatically');
    $assert(Mail::sent(OperationalEventMail::class)->count() === 1, 'Unexpected extra transmission');
    $one = User::factory()->create(['role' => 'technician']);
    $two = User::factory()->create(['role' => 'technician']);
    $assignmentOrder = app(OrderWorkflow::class)->open($admin, ['customer_id' => $customer->id, 'equipment_id' => $equipment->id,
        'reported_problem' => 'Isolated assignment', 'service_type' => 'repair', 'priority' => 'normal']);
    $assign = function (User $tech) use ($assignmentOrder, $admin) {
        $assigned = app(TeamAssignments::class)->assign($assignmentOrder, $admin, ['assigned_technician_id' => $tech->id,
            'assignment_version' => $assignmentOrder->fresh()->assignment_version, 'notes' => 'Isolated reassignment']);

        return EmailDelivery::where('service_order_id', $assigned->id)->where('event_type', 'assigned')->where('context->assignment_version', $assigned->assignment_version)->sole();
    };
    $first = $assign($one);
    $second = $assign($two);
    $last = $assign($one);
    $history = $assignmentOrder->assignments()->orderBy('id')->get()->toArray();
    foreach ([$first, $second, $last, $last] as $delivery) {
        $processor->process($delivery->id);
    }
    $assert([$first->fresh()->status, $second->fresh()->status, $last->fresh()->status] === ['cancelled', 'cancelled', 'sent'], 'A B A revived an old assignment');
    $assert(Mail::sent(OperationalEventMail::class)->count() === 2, 'Assignment replay duplicated fake message');
    $assert($history === $assignmentOrder->assignments()->orderBy('id')->get()->toArray(), 'Delivery changed assignment history');
    DB::beginTransaction();
    $assign($two);
    DB::rollBack();
    $assert($assignmentOrder->fresh()->assignment_version === 3 && $assignmentOrder->assignments()->count() === 3, 'Assignment rollback advanced version or history');
    $one->update(['email' => 'new-unverified-tech@example.test']);
    $assert($one->fresh()->email_verified_at === null, 'Email verification inherited after address update');
    $assert(DB::transaction(fn () => app(EmailAuthorization::class)->resolve($last)) === null, 'Unverified new address authorized');
    $path = ['database/migrations/2026_12_09_000018_create_operational_email_tables.php'];
    $assert(Artisan::call('migrate:rollback', ['--path' => $path, '--step' => 1, '--force' => true]) === 0, 'Email rollback failed');
    $assert(! Schema::hasTable('email_deliveries') && ! Schema::hasTable('communication_preferences'), 'Email tables survived rollback');
    $assert(Artisan::call('migrate', ['--path' => $path, '--force' => true]) === 0, 'Email remigration failed');
    echo json_encode(['outcome' => 'passed', 'server' => $server, 'isolation' => 'REPEATABLE-READ', 'worker_connections' => $connections,
        'fake_messages_from_concurrent_workers' => $messages, 'recovery' => 'passed', 'assignment_a_b_a' => 'passed', 'email_verification_invalidation' => 'passed',
        'unknown_handoff_not_retried' => true, 'rollback_remigration' => 'passed', 'real_email_sent' => false], JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    fwrite(STDERR, json_encode(['outcome' => 'failed', 'exception_type' => $e::class, 'check' => $e instanceof QueryException ? 'isolated_sql_failure' : $e->getMessage()]));
    exit(1);
}
