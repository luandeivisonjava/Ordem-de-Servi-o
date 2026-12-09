<?php

// Opt-in. Only a dedicated Docker schema/user is accepted; never reads the project's .env.
use App\Models\Equipment;
use App\Models\NotificationOutbox;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\Notifications\OutboxAlerts;
use App\Services\Notifications\OutboxDispatcher;
use App\Services\Notifications\OutboxProcessor;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Stock\StockService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

if (! in_array($argv[1] ?? '', ['--run-isolated', '--worker', '--queue-worker', '--stock-delivery'], true)) {
    fwrite(STDERR, "Explicit isolated mode and external configuration required.\n");
    exit(2);
}
$file = realpath($argv[2] ?? '');
if (! $file || ! is_file($file)) {
    exit(2);
}
$cfg = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
if (! preg_match('/^outbox_audit_[a-f0-9]{12}$/D', $cfg['database'] ?? '') || ($cfg['host'] ?? '') !== '127.0.0.1' || (int) ($cfg['port'] ?? 0) === 3306 || ($cfg['user'] ?? '') !== 'outbox_audit') {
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
$assert = function (bool $condition, string $name): void {
    if (! $condition) {
        throw new RuntimeException($name);
    }
};
$db = DB::connection();
$assert($db->getDatabaseName() === $cfg['database'] && (int) $db->getConfig('port') === (int) $cfg['port'], 'Isolated connection required');
$server = $db->selectOne('SELECT VERSION() AS version, @@version_comment AS vendor, DATABASE() AS db');
$assert(str_contains($server->vendor, 'MySQL') && ! str_contains($server->version, 'MariaDB'), 'Oracle MySQL required');
$assert($server->version === '8.4.11', 'MySQL 8.4.11 required for this integration');
$db->statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$assert($db->selectOne('SELECT @@transaction_isolation AS level')->level === 'REPEATABLE-READ', 'Repeatable read required');
try {
    if ($argv[1] === '--stock-delivery') {
        $productId = (int) ($argv[4] ?? 0);
        $paused = false;
        DB::listen(function (QueryExecuted $query) use (&$paused, $directory, $productId, $db, $assert) {
            if ($paused || ! str_contains($query->sql, 'from `customers`') || $db->transactionLevel() !== 1) {
                return;
            }
            $paused = true;
            $assert(StockBalance::where('product_id', $productId)->value('quantity_on_hand') === '0.000', 'Initial snapshot missing');
            file_put_contents($directory.'/stock-'.$productId.'.ready', 'snapshot-established');
            $start = microtime(true);
            while (! is_file($directory.'/stock-'.$productId.'.go')) {
                if (microtime(true) - $start > 15) {
                    throw new RuntimeException('Stock writer barrier timeout');
                }
                usleep(20000);
            }
            // A normal read still sees zero after the other connection committed.
            $assert(StockBalance::where('product_id', $productId)->value('quantity_on_hand') === '0.000', 'Snapshot was not retained');
        });
        app(OutboxProcessor::class)->process($argv[3]);
        $assert($paused, 'Delivery snapshot barrier not reached');
        echo json_encode(['outcome' => NotificationOutbox::findOrFail($argv[3])->outcome, 'snapshot' => 'retained']);
        exit(0);
    }
    if ($argv[1] === '--worker') {
        $ready = $directory.'/worker-'.($argv[4] ?? '').'.ready';
        if (! in_array($argv[4] ?? '', ['one', 'two'], true)) {
            throw new RuntimeException('Invalid worker');
        }
        $connectionId = $db->selectOne('SELECT CONNECTION_ID() AS id')->id;
        file_put_contents($ready, (string) $connectionId);
        $start = microtime(true);
        while (! is_file($directory.'/go')) {
            if (microtime(true) - $start > 15) {
                throw new RuntimeException('Worker barrier timeout');
            } usleep(20000);
        }
        app(OutboxProcessor::class)->process($argv[3]);
        echo json_encode(['connection_id' => $connectionId]);
        exit(0);
    }
    if ($argv[1] === '--queue-worker') {
        $code = Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'notifications', '--once' => true, '--stop-when-empty' => true]);
        exit($code);
    }
    $assert(Artisan::call('migrate', ['--force' => true]) === 0, 'Isolated migrations failed');
    $admin = User::factory()->create(['role' => 'admin']);
    $attendant = User::factory()->create(['role' => 'attendant']);
    $open = function () use ($admin) {
        $equipment = Equipment::factory()->create();

        return app(OrderWorkflow::class)->open($admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Isolated integration', 'service_type' => 'repair', 'priority' => 'normal']);
    };
    DB::beginTransaction();
    $open();
    $assert(NotificationOutbox::count() === 1, 'Transactional event missing');
    DB::rollBack();
    $assert(NotificationOutbox::count() === 0, 'Rollback left an event');
    $open();
    $event = NotificationOutbox::sole();
    $processes = [];
    foreach (['one', 'two'] as $name) {
        $p = new Process([PHP_BINARY, __FILE__, '--worker', $file, $event->id, $name]);
        $p->setTimeout(25);
        $p->start();
        $processes[] = $p;
    }
    $start = microtime(true);
    while (! is_file($directory.'/worker-one.ready') || ! is_file($directory.'/worker-two.ready')) {
        if (microtime(true) - $start > 15) {
            throw new RuntimeException('Workers unavailable');
        }usleep(20000);
    }
    touch($directory.'/go');
    $connections = [];
    foreach ($processes as $p) {
        $p->wait();
        $assert($p->isSuccessful(), 'Worker failed');
        $connections[] = json_decode($p->getOutput(), true, flags: JSON_THROW_ON_ERROR)['connection_id'];
    }
    $assert(count(array_unique($connections)) === 2, 'Connections not independent');
    $assert($event->fresh()->status === 'processed' && $event->fresh()->attempts === 1, 'Duplicate claim or unfinished delivery');
    $assert($attendant->inbox()->count() === 1, 'Concurrent delivery duplicated notification');
    $open();
    $pending = NotificationOutbox::where('status', 'pending')->sole();
    $assert(app(OutboxDispatcher::class)->dispatch(100) === 1 && DB::table('jobs')->count() === 1, 'Queue publication failed');
    $assert($attendant->inbox()->count() === 1, 'Synchronous delivery detected');
    $worker = new Process([PHP_BINARY, __FILE__, '--queue-worker', $file]);
    $worker->setTimeout(30);
    $worker->mustRun();
    $assert($pending->fresh()->status === 'processed' && $attendant->inbox()->count() === 2 && DB::table('jobs')->count() === 0, 'Actual queue worker failed');
    $open();
    $abandoned = NotificationOutbox::where('status', 'pending')->sole();
    $processor = app(OutboxProcessor::class);
    $processor->claim($abandoned->id);
    $assert($processor->claim($abandoned->id) === null, 'Active lease stolen');
    $abandoned->update(['locked_until' => now()->subSecond()]);
    $processor->process($abandoned->id);
    $assert($abandoned->fresh()->attempts === 2 && $attendant->inbox()->count() === 3, 'Abandoned lease not recovered');
    $stockResults = [];
    foreach (['5' => 'skipped_obsolete', '1' => 'delivered'] as $quantity => $expected) {
        $category = ProductCategory::create(['name' => 'Isolated stock '.$quantity, 'is_active' => true]);
        $product = Product::create(['product_category_id' => $category->id, 'code' => 'RR-'.$quantity, 'name' => 'Isolated stock', 'unit_of_measure' => 'UN', 'reference_cost' => '0.00', 'sale_price' => '1.00', 'is_active' => true]);
        app(StockService::class)->minimum($admin, $product, '2');
        app(OutboxAlerts::class)->scan();
        $event = NotificationOutbox::where('event_type', 'stock_low')->where('subject_id', $product->id)->where('recipient_id', $attendant->id)->sole();
        $stockWorker = new Process([PHP_BINARY, __FILE__, '--stock-delivery', $file, $event->id, (string) $product->id]);
        $stockWorker->setTimeout(30);
        $stockWorker->start();
        $start = microtime(true);
        while (! is_file($directory.'/stock-'.$product->id.'.ready')) {
            if (! $stockWorker->isRunning() || microtime(true) - $start > 15) {
                throw new RuntimeException('Stock delivery unavailable: '.$stockWorker->getErrorOutput());
            }
            usleep(20000);
        }
        $before = $attendant->inbox()->count();
        app(StockService::class)->perform($admin, 'entry', ['product_id' => $product->id, 'quantity' => (string) $quantity,
            'confirmed' => true, 'description' => 'Isolated concurrent replenishment', 'operation_key' => (string) Str::uuid()]);
        touch($directory.'/stock-'.$product->id.'.go');
        $stockWorker->wait();
        $assert($stockWorker->isSuccessful(), 'Stock delivery failed');
        $result = json_decode($stockWorker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $assert($result['snapshot'] === 'retained' && $result['outcome'] === $expected, 'Current balance was not used');
        $assert($attendant->inbox()->count() === $before + ($expected === 'delivered' ? 1 : 0), 'Incorrect stock notification count');
        $assert($event->fresh()->status === 'processed', 'Stock event not finalized');
        app(OutboxProcessor::class)->process($event->id);
        $assert($attendant->inbox()->count() === $before + ($expected === 'delivered' ? 1 : 0), 'Stock replay duplicated notice');
        $stockResults[(string) $quantity] = $expected;
    }
    $paths = ['database/migrations/2026_12_09_000017_create_notification_outbox_table.php', 'database/migrations/2026_12_09_000018_create_operational_email_tables.php'];
    $assert(Artisan::call('migrate:rollback', ['--path' => $paths, '--step' => 2, '--force' => true]) === 0, 'Outbox rollback failed');
    $assert(! Schema::hasTable('notification_outbox'), 'Outbox table survived rollback');
    $assert(Artisan::call('migrate', ['--path' => $paths, '--force' => true]) === 0, 'Outbox remigration failed');
    echo json_encode(['outcome' => 'passed', 'server' => $server, 'isolation' => 'REPEATABLE-READ', 'stock_replenishment' => $stockResults, 'worker_connections' => $connections, 'concurrency' => 'two_workers_one_delivery', 'queue_worker' => 'passed', 'rollback_remigration' => 'passed'], JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    fwrite(STDERR, json_encode(['outcome' => 'failed', 'exception_type' => $e::class, 'code' => $e->getCode(), 'check' => $e instanceof QueryException ? 'isolated_sql_failure' : $e->getMessage()]));
    exit(1);
}
