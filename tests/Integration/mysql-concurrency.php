<?php

// Opt-in integration audit. Never uses the application database for fixtures or migrations.
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\FinancialEntry;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceOrder;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\TechnicalSpecialty;
use App\Models\User;
use App\Services\Finance\FinancialService;
use App\Services\ServiceOrders\OrderQuotes;
use App\Services\ServiceOrders\OrderReceipt;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Services\Stock\StockService;
use App\Services\Team\TeamAssignments;
use App\Services\Team\TeamService;
use App\Support\FinancialQueries;
use App\Support\StockQuantity;
use Database\Seeders\FinancialCategorySeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function auditConnection(string $database): void
{
    if (! preg_match('/^os_audit_\d{14}_[a-f0-9]{12}$/D', $database) || $database === config('database.connections.mysql.database')) {
        throw new RuntimeException('The isolated database name is invalid or matches the application database.');
    }
    $connection = config('database.connections.mysql');
    $connection['database'] = $database;
    $connection['url'] = null;
    $connection['engine'] = 'InnoDB';
    config(['database.default' => 'os_audit', 'database.connections.os_audit' => $connection]);
    DB::purge('os_audit');
    if (DB::connection()->getDatabaseName() !== $database) {
        throw new RuntimeException('Isolation check failed.');
    }
}

function auditPhotos(string $directory): array
{
    $photos = [];
    for ($index = 0; $index < 5; $index++) {
        $path = $directory.'/input-'.$index.'.png';
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII='));
        $photos[] = new UploadedFile($path, 'photo.png', 'image/png', null, true);
    }

    return $photos;
}

if (($argv[1] ?? '') === '--worker') {
    try {
        $job = json_decode(file_get_contents($argv[2]), true, flags: JSON_THROW_ON_ERROR);
        auditConnection($job['database']);
        config(['filesystems.disks.service_order_photos.root' => $job['directory'].'/stored']);
        $actor = User::findOrFail($job['actor']);
        $order = isset($job['order']) ? ServiceOrder::findOrFail($job['order']) : null;
        $connectionId = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        file_put_contents($job['ready'], (string) $connectionId);
        $deadline = microtime(true) + 25;
        while (! file_exists($job['go'])) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Worker barrier timed out.');
            }
            usleep(10000);
            clearstatcache();
        }
        file_put_contents($job['directory'].'/started', 'started');
        $result = match ($job['operation']) {
            'open' => app(OrderWorkflow::class)->open($actor, $job['data']),
            'prepare' => app(OrderQuotes::class)->prepare($order, $actor, $job['data']),
            'decide' => app(OrderQuotes::class)->decide($order, $actor, $job['data']),
            'transition' => app(OrderWorkflow::class)->transition($order, $actor, $job['data']),
            'receive' => app(OrderReceipt::class)->receive($order, $actor, [...$job['data'], 'photos' => auditPhotos($job['directory'])]),
            'stock' => app(StockService::class)->perform($actor, $job['stock_action'], $job['data'], $order),
            'finance' => app(FinancialService::class)->record($actor, FinancialAccount::findOrFail($job['account']), $job['data'], isset($job['original']) ? FinancialEntry::findOrFail($job['original']) : null),
            'finance_sync' => app(FinancialService::class)->fromOrder($order, $actor),
            'finance_discount' => app(FinancialService::class)->change($actor, FinancialAccount::findOrFail($job['account']), 'discount', $job['data']),
            'team_assign' => app(TeamAssignments::class)->assign($order, $actor, $job['data']),
            'team_save' => app(TeamService::class)->save($actor, $job['data'], User::findOrFail($job['target'])),
        };
        echo json_encode(['outcome' => 'ok', 'connection' => $connectionId, 'number' => $result instanceof ServiceOrder ? $result->order_number : null, 'movement_id' => $result instanceof StockMovement ? $result->id : null, 'financial_id' => $result instanceof FinancialEntry || $result instanceof FinancialAccount ? $result->id : null]);
        exit(0);
    } catch (ValidationException $exception) {
        echo json_encode(['outcome' => 'rejected', 'connection' => $connectionId ?? null, 'errors' => $exception->errors()]);
        exit(0);
    } catch (Throwable $exception) {
        // No credentials, SQL bindings or exception traces are returned by workers.
        echo json_encode(['outcome' => 'error', 'type' => $exception::class, 'code' => $exception->getCode()]);
        exit(1);
    }
}

if (($argv[1] ?? '') !== '--run-isolated') {
    fwrite(STDERR, "Usage: php tests/Integration/mysql-concurrency.php --run-isolated\nCreates and drops only a uniquely named os_audit_* database.\n");
    exit(2);
}

$database = 'os_audit_'.date('YmdHis').'_'.bin2hex(random_bytes(6));
$directory = sys_get_temp_dir().'/'.$database;
mkdir($directory, 0700);
$adminConfig = config('database.connections.mysql');
$adminConfig['database'] = 'information_schema';
$adminConfig['url'] = null;
config(['database.connections.os_audit_admin' => $adminConfig]);
$admin = DB::connection('os_audit_admin');
$created = false;
$report = [];

function auditAssert(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function race(array $jobs, string $database, string $directory, ?int $orderId = null, bool $sequence = false, ?int $stockProductId = null, ?int $financialAccountId = null, bool $teamSecurity = false, ?int $teamUserId = null): array
{
    $run = $directory.'/race-'.bin2hex(random_bytes(4));
    mkdir($run, 0700);
    $processes = [];
    $blocker = DB::connection();
    $blocker->beginTransaction();
    if ($teamSecurity) {
        $blocker->table('team_security_locks')->where('name', 'accounts')->lockForUpdate()->first();
    }
    if ($teamUserId !== null) {
        $blocker->table('users')->where('id', $teamUserId)->lockForUpdate()->first();
    }
    if ($stockProductId !== null) {
        $blocker->table('stock_balances')->where('product_id', $stockProductId)->lockForUpdate()->first();
    }
    if ($sequence) {
        $blocker->table('service_order_sequences')->where('year', now()->year)->lockForUpdate()->first();
    }
    if ($orderId !== null) {
        $blocker->table('service_orders')->where('id', $orderId)->lockForUpdate()->first();
    }
    if ($financialAccountId !== null) {
        $blocker->table('financial_accounts')->where('id', $financialAccountId)->lockForUpdate()->first();
    }
    try {
        foreach ($jobs as $index => $job) {
            $workerDirectory = $run.'/'.$index;
            mkdir($workerDirectory, 0700);
            $payload = [...$job, 'database' => $database, 'directory' => $workerDirectory, 'ready' => $workerDirectory.'/ready', 'go' => $run.'/go'];
            $input = $workerDirectory.'/job.json';
            file_put_contents($input, json_encode($payload, JSON_THROW_ON_ERROR));
            $command = [PHP_BINARY, '-c', php_ini_loaded_file(), __FILE__, '--worker', $input];
            $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $workerDirectory.'/out.json', 'w'], 2 => ['file', $workerDirectory.'/err.log', 'w']], $pipes, dirname(__DIR__, 2));
            if (! is_resource($process)) {
                throw new RuntimeException('Cannot start independent PHP worker.');
            }
            fclose($pipes[0]);
            $processes[] = ['process' => $process, 'directory' => $workerDirectory];
        }
        $deadline = microtime(true) + 25;
        do {
            $ready = array_filter($processes, fn ($process) => file_exists($process['directory'].'/ready'));
            if (count($ready) === count($processes)) {
                break;
            }
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Workers did not reach the start barrier.');
            }
            usleep(10000);
        } while (true);
        file_put_contents($run.'/go', 'start');
        // The parent holds the real row lock until every worker is waiting inside InnoDB.
        $waiting = 0;
        $deadline = microtime(true) + 15;
        do {
            $ids = array_map(fn ($process) => (int) file_get_contents($process['directory'].'/ready'), $processes);
            $transactions = DB::connection('os_audit_admin')->getPdo()->query('SELECT trx_mysql_thread_id, trx_state FROM information_schema.INNODB_TRX')->fetchAll(PDO::FETCH_ASSOC);
            $waiting = count(array_filter($transactions, fn ($transaction) => in_array((int) $transaction['trx_mysql_thread_id'], $ids, true) && $transaction['trx_state'] === 'LOCK WAIT'));
            if ($waiting === count($processes)) {
                break;
            }
            if (microtime(true) > $deadline) {
                $states = DB::connection('os_audit_admin')->table('information_schema.PROCESSLIST')->whereIn('ID', $ids)->get(['ID', 'STATE', 'COMMAND', 'INFO'])->toArray();
                throw new RuntimeException('Real InnoDB lock contention was not observed for every worker: '.json_encode(['waiting' => $waiting, 'transactions' => $transactions, 'states' => $states, 'started' => array_map(fn ($p) => file_exists($p['directory'].'/started'), $processes)]));
            }
            // InnoDB caches these diagnostic tables; polling too quickly can retain a stale snapshot.
            usleep(300000);
        } while (true);
        $blocker->commit();
        $results = [];
        foreach ($processes as $process) {
            $exit = proc_close($process['process']);
            $result = json_decode(file_get_contents($process['directory'].'/out.json'), true, flags: JSON_THROW_ON_ERROR);
            auditAssert($exit === 0 && in_array($result['outcome'], ['ok', 'rejected'], true), 'Unexpected worker failure: '.json_encode($result));
            $results[] = $result;
        }
        auditAssert(count(array_unique(array_column($results, 'connection'))) === count($jobs), 'Workers did not use independent database connections.');

        return ['waiting_connections' => $waiting, 'results' => $results];
    } finally {
        if ($blocker->transactionLevel() > 0) {
            $blocker->rollBack();
        }
        foreach ($processes as $process) {
            if (is_resource($process['process'])) {
                proc_terminate($process['process']);
                proc_close($process['process']);
            }
        }
    }
}

try {
    $admin->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $created = true;
    auditConnection($database);
    $report['server'] = DB::selectOne('SELECT VERSION() AS version')->version;
    try {
        $report['isolation'] = DB::selectOne('SELECT @@transaction_isolation AS isolation')->isolation;
    } catch (QueryException) {
        $report['isolation'] = DB::selectOne('SELECT @@tx_isolation AS isolation')->isolation;
    }
    // Build the prior schema and a real legacy quote before applying the new catalog migrations.
    $legacyPaths = array_map(fn ($path) => 'database/migrations/'.basename($path), array_filter(glob(database_path('migrations/*.php')), fn ($path) => basename($path) <= '2026_12_08_000008_create_service_order_tables.php'));
    Artisan::call('migrate', ['--database' => 'os_audit', '--path' => $legacyPaths, '--force' => true]);
    $legacyActor = User::factory()->create(['role' => 'admin']);
    $legacyEquipment = Equipment::factory()->create();
    $legacyOrder = new ServiceOrder(['customer_id' => $legacyEquipment->customer_id, 'equipment_id' => $legacyEquipment->id, 'reported_problem' => 'Legacy fixture', 'service_type' => 'repair', 'priority' => 'normal']);
    $legacyOrder->order_number = 'LEGACY-REFERENCE';
    $legacyOrder->opened_by = $legacyActor->id;
    $legacyOrder->status = 'open';
    $legacyOrder->save();
    $legacyQuote = $legacyOrder->quotes()->create(['version' => 1, 'subtotal' => '8.90', 'discount' => '0.00', 'total' => '8.90', 'status' => 'pending', 'prepared_by' => $legacyActor->id]);
    $legacyItem = $legacyQuote->items()->create(['item_type' => 'part', 'description' => 'Legacy item', 'quantity' => 1, 'unit_price' => '8.90', 'total' => '8.90']);
    $legacyColumns = array_keys($legacyItem->getAttributes());
    $legacyBefore = DB::table('service_order_quote_items')->where('id', $legacyItem->id)->first($legacyColumns);
    Artisan::call('migrate', ['--database' => 'os_audit', '--force' => true]);
    auditAssert((array) $legacyBefore === (array) DB::table('service_order_quote_items')->where('id', $legacyItem->id)->first($legacyColumns), 'New migrations modified legacy quote values.');
    $report['legacy_quote_migration'] = 'passed';
    $baselineOrders = ServiceOrder::count();
    $engines = $admin->table('information_schema.TABLES')->where('TABLE_SCHEMA', $database)->where('TABLE_TYPE', 'BASE TABLE')->pluck('ENGINE')->unique()->all();
    auditAssert($engines === ['InnoDB'], 'All test tables must use InnoDB.');
    $report['engines'] = $engines;
    $actor = User::factory()->create(['role' => 'admin']);
    $open = function () use ($actor) {
        $equipment = Equipment::factory()->create();

        return app(OrderWorkflow::class)->open($actor, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Audit fixture', 'service_type' => 'repair', 'priority' => 'normal']);
    };
    $baseJob = ['actor' => $actor->id];
    $jobs = [];
    foreach (range(1, 4) as $index) {
        $equipment = Equipment::factory()->create();
        $jobs[] = [...$baseJob, 'operation' => 'open', 'data' => ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Audit fixture', 'service_type' => 'repair', 'priority' => 'normal']];
    }
    // Missing sequence row is also locked through the initial upsert/gap lock.
    $report['numbering_first_sequence'] = race($jobs, $database, $directory, sequence: true);
    $numbers = array_column($report['numbering_first_sequence']['results'], 'number');
    auditAssert(count(array_unique($numbers)) === 4 && ServiceOrder::count() === $baselineOrders + 4, 'Concurrent order numbers were not unique.');
    $report['numbering_existing_sequence'] = race($jobs, $database, $directory, sequence: true);
    auditAssert(ServiceOrder::count() === $baselineOrders + 8 && ServiceOrder::distinct()->count('order_number') === $baselineOrders + 8, 'Existing sequence lost or duplicated a number.');

    $order = $open();
    DB::table('service_orders')->where('id', $order->id)->update(['status' => 'under_evaluation']);
    $order->assessments()->create(['technician_id' => $actor->id, 'diagnosis' => 'Audit fixture', 'assessed_at' => now()]);
    $serviceCategory = ServiceCategory::create(['name' => 'Audit services', 'is_active' => true]);
    $productCategory = ProductCategory::create(['name' => 'Audit products', 'is_active' => true]);
    $service = Service::create(['service_category_id' => $serviceCategory->id, 'code' => 'AUDIT-SERVICE', 'name' => 'Original service', 'description' => 'Original procedure', 'price' => '10.00', 'is_active' => true]);
    $product = Product::create(['product_category_id' => $productCategory->id, 'code' => 'AUDIT-PRODUCT', 'name' => 'Original product', 'reference_cost' => '5.00', 'sale_price' => '20.00', 'unit_of_measure' => 'PC', 'is_active' => true]);
    $quoteData = ['items' => [['item_type' => 'service', 'service_id' => $service->id, 'quantity' => 1], ['item_type' => 'part', 'product_id' => $product->id, 'quantity' => 1]]];
    $prepare = [...$baseJob, 'order' => $order->id, 'operation' => 'prepare', 'data' => $quoteData];
    $report['quote_versions'] = race([$prepare, $prepare], $database, $directory, $order->id);
    auditAssert($order->quotes()->count() === 2 && $order->quotes()->where('status', 'pending')->count() === 1, 'Concurrent quote versions are inconsistent.');
    auditAssert($order->quotes()->orderBy('version')->pluck('version')->all() === [1, 2], 'Quote version numbers are not consecutive.');
    auditAssert($order->statusHistories()->where('event_type', 'quote_prepared')->count() === 2, 'A quote publication has no matching history.');
    $snapshotBefore = $order->quotes()->orderByDesc('version')->first()->items()->orderBy('id')->get()->toJson();
    $service->update(['name' => 'Changed service', 'price' => '99.99', 'is_active' => false]);
    $product->update(['name' => 'Changed product', 'sale_price' => '99.99', 'unit_of_measure' => 'KIT', 'is_active' => false]);
    auditAssert($snapshotBefore === $order->quotes()->orderByDesc('version')->first()->items()->orderBy('id')->get()->toJson(), 'Catalog edits changed quote snapshots.');
    try {
        app(OrderQuotes::class)->prepare($order, $actor, $quoteData);
        throw new RuntimeException('Inactive catalog items were accepted.');
    } catch (ValidationException) {
        auditAssert($order->quotes()->count() === 2, 'Rejected catalog item left a partial version.');
    }
    $report['catalog_snapshots_and_inactive_items'] = 'passed';
    $quoteId = $order->quotes()->orderByDesc('version')->value('id');
    $decision = [...$baseJob, 'order' => $order->id, 'operation' => 'decide', 'data' => ['quote_id' => $quoteId, 'decision' => 'approved', 'notes' => 'Audit approval']];
    $reject = $decision;
    $reject['data']['decision'] = 'rejected';
    $report['approval_vs_rejection'] = race([$decision, $reject], $database, $directory, $order->id);
    auditAssert(count(array_filter($report['approval_vs_rejection']['results'], fn ($r) => $r['outcome'] === 'ok')) === 1, 'More than one quote decision succeeded.');
    auditAssert($order->statusHistories()->where('event_type', 'quote_decided')->count() === 1, 'Quote decision history was duplicated.');
    $decidedQuote = $order->quotes()->findOrFail($quoteId);
    auditAssert($decidedQuote->status === $order->fresh()->status->value && $decidedQuote->approved_by === $actor->id, 'Decision and order states or authors differ.');

    $incompatibleOrder = $open();
    DB::table('service_orders')->where('id', $incompatibleOrder->id)->update(['status' => 'quality_check', 'quality_cycle' => 1, 'solution_description' => 'Audit solution']);
    $incompatibleOrder->quotes()->create(['version' => 1, 'subtotal' => '10.00', 'discount' => '0.00', 'total' => '10.00', 'status' => 'approved', 'prepared_by' => $actor->id]);
    $incompatibleOrder->qualityChecks()->create(['quality_cycle' => 1, 'checked_by' => $actor->id, 'procedures' => 'Audit', 'result' => 'passed', 'checked_at' => now()]);
    $completion = [...$baseJob, 'order' => $incompatibleOrder->id, 'operation' => 'transition', 'data' => ['status' => 'completed', 'final_result' => 'Audit passed']];
    $rework = [...$baseJob, 'order' => $incompatibleOrder->id, 'operation' => 'transition', 'data' => ['status' => 'in_progress']];
    $report['incompatible_transitions'] = race([$completion, $rework], $database, $directory, $incompatibleOrder->id);
    auditAssert(count(array_filter($report['incompatible_transitions']['results'], fn ($r) => $r['outcome'] === 'ok')) === 1, 'Incompatible transitions both succeeded.');
    auditAssert($incompatibleOrder->statusHistories()->where('event_type', 'transition')->count() === 1, 'Incompatible transition histories are inconsistent.');

    $transitionOrder = $open();
    DB::table('service_orders')->where('id', $transitionOrder->id)->update(['status' => 'received']);
    $transition = [...$baseJob, 'order' => $transitionOrder->id, 'operation' => 'transition', 'data' => ['status' => 'under_evaluation']];
    $report['duplicate_transition'] = race([$transition, $transition], $database, $directory, $transitionOrder->id);
    auditAssert($transitionOrder->statusHistories()->where('event_type', 'transition')->count() === 1, 'Transition history was duplicated.');

    $receiptOrder = $open();
    $receipt = [...$baseJob, 'order' => $receiptOrder->id, 'operation' => 'receive', 'data' => ['physical_condition' => 'Audit', 'functional_condition' => 'Audit']];
    $report['duplicate_receipt'] = race([$receipt, $receipt], $database, $directory, $receiptOrder->id);
    auditAssert($receiptOrder->receipt()->count() === 1 && $receiptOrder->photos()->count() === 5, 'Duplicate receipt/photos were persisted.');
    auditAssert($receiptOrder->statusHistories()->where('event_type', 'received')->count() === 1, 'Receipt history was duplicated.');
    auditAssert(count(glob($directory.'/race-*/*/stored/*/*/*.png')) === 5, 'Concurrent receipt left duplicated or orphan photo files.');

    $deliveryOrder = $open();
    DB::table('service_orders')->where('id', $deliveryOrder->id)->update(['status' => 'ready_for_delivery', 'completed_at' => now()]);
    $delivery = [...$baseJob, 'order' => $deliveryOrder->id, 'operation' => 'transition', 'data' => ['status' => 'delivered', 'delivery_recipient' => 'Audit recipient']];
    $report['duplicate_delivery'] = race([$delivery, $delivery], $database, $directory, $deliveryOrder->id);
    auditAssert($deliveryOrder->statusHistories()->where('new_status', 'delivered')->count() === 1, 'Delivery history was duplicated.');
    auditAssert($deliveryOrder->fresh()->delivered_at !== null && $deliveryOrder->fresh()->delivered_by === $actor->id, 'Delivery audit fields were not recorded.');

    $rollbackOrder = $open();
    DB::table('service_orders')->where('id', $rollbackOrder->id)->update(['status' => 'ready_for_delivery', 'completed_at' => now()]);
    DB::unprepared("CREATE TRIGGER audit_reject_history BEFORE INSERT ON service_order_status_histories FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit forced history failure'");
    try {
        try {
            app(OrderWorkflow::class)->transition($rollbackOrder, $actor, ['status' => 'delivered', 'delivery_recipient' => 'Audit']);
            throw new RuntimeException('Forced history failure did not abort delivery.');
        } catch (QueryException) {
            auditAssert($rollbackOrder->fresh()->status->value === 'ready_for_delivery' && $rollbackOrder->fresh()->delivered_at === null, 'Delivery was partially committed after history failure.');
            auditAssert($rollbackOrder->statusHistories()->count() === 1, 'Failed delivery persisted history.');
            $report['history_failure_rollback'] = 'passed';
        }
    } finally {
        DB::unprepared('DROP TRIGGER audit_reject_history');
    }
    $stock = app(StockService::class);
    $stockProduct = function () use ($productCategory) {
        return Product::create(['product_category_id' => $productCategory->id, 'code' => 'STOCK-'.bin2hex(random_bytes(4)), 'name' => 'Stock audit fixture', 'reference_cost' => '1.00', 'sale_price' => '2.00', 'unit_of_measure' => 'PC', 'is_active' => true]);
    };
    $stockData = fn (array $extra = []) => ['operation_key' => (string) Str::uuid(), 'confirmed' => true, 'description' => 'Stock isolated audit', ...$extra];
    $stockJob = fn (string $action, array $data, ?ServiceOrder $os = null) => [...$baseJob, 'operation' => 'stock', 'stock_action' => $action, ...($os ? ['order' => $os->id] : []), 'data' => $data];
    $stockOrder = function (Product $p, string $status = 'approved') use ($open, $actor) {
        $os = $open();
        DB::table('service_orders')->where('id', $os->id)->update(['status' => $status]);
        $q = $os->quotes()->create(['version' => 1, 'subtotal' => '20.00', 'discount' => '0.00', 'total' => '20.00', 'status' => 'approved', 'prepared_by' => $actor->id]);
        $q->items()->create(['product_id' => $p->id, 'item_type' => 'part', 'description' => 'Stock fixture', 'quantity' => 10, 'unit_price' => '2.00', 'total' => '20.00', 'unit_of_measure_snapshot' => 'PC']);

        return $os->refresh();
    };
    $p = $stockProduct();
    $stock->perform($actor, 'entry', $stockData(['product_id' => $p->id, 'quantity' => '10']));
    $a = $stockOrder($p);
    $b = $stockOrder($p);
    $reserveJob = fn ($os) => $stockJob('reserve', $stockData(['product_id' => $p->id, 'quantity' => '7', 'quote_item_id' => $os->quotes()->first()->items()->value('id')]), $os);
    $report['stock_concurrent_reservations'] = race([$reserveJob($a), $reserveJob($b)], $database, $directory, stockProductId: $p->id);
    auditAssert(count(array_filter($report['stock_concurrent_reservations']['results'], fn ($r) => $r['outcome'] === 'ok')) === 1, 'Two orders reserved the same available stock.');
    auditAssert($p->stockBalance()->sole()->quantity_on_hand === '10.000' && $p->stockBalance()->sole()->quantity_reserved === '7.000', 'Reservation balance mismatch.');
    $p2 = $stockProduct();
    $stock->perform($actor, 'entry', $stockData(['product_id' => $p2->id, 'quantity' => '5']));
    $report['stock_entry_vs_exit'] = race([$stockJob('entry', $stockData(['product_id' => $p2->id, 'quantity' => '3'])), $stockJob('exit', $stockData(['product_id' => $p2->id, 'quantity' => '7']))], $database, $directory, stockProductId: $p2->id);
    $ledger = 0;
    foreach ($p2->stockMovements()->get() as $m) {
        $ledger += ($m->movement_type->value === 'exit' ? -1 : 1) * StockQuantity::milli($m->quantity);
    }
    auditAssert($ledger >= 0 && $p2->stockBalance()->sole()->quantity_on_hand === StockQuantity::decimal($ledger), 'Concurrent entry/exit broke balance-ledger consistency.');
    $p3 = $stockProduct();
    $stock->perform($actor, 'entry', $stockData(['product_id' => $p3->id, 'quantity' => '10']));
    $os = $stockOrder($p3, 'in_progress');
    $reserved = $stock->perform($actor, 'reserve', $stockData(['product_id' => $p3->id, 'quantity' => '6', 'quote_item_id' => $os->quotes()->first()->items()->value('id')]), $os)->stock_reservation_id;
    $report['stock_consumption_vs_release'] = race([$stockJob('consume', $stockData(['reservation_id' => $reserved, 'quantity' => '4']), $os), $stockJob('release', $stockData(['reservation_id' => $reserved]), $os)], $database, $directory, $os->id, stockProductId: $p3->id);
    $res = StockReservation::findOrFail($reserved);
    $used = StockQuantity::milli($res->quantity_consumed, null, true);
    auditAssert($res->remaining() === 0 && $p3->stockBalance()->sole()->quantity_reserved === '0.000' && $p3->stockBalance()->sole()->quantity_on_hand === StockQuantity::decimal(10000 - $used), 'Consumption/release balance mismatch.');
    $p4 = $stockProduct();
    $stock->minimum($actor, $p4, '0');
    $same = $stockJob('entry', $stockData(['product_id' => $p4->id, 'quantity' => '2']));
    $report['stock_duplicate_operation'] = race([$same, $same], $database, $directory, stockProductId: $p4->id);
    auditAssert($p4->stockBalance()->sole()->quantity_on_hand === '2.000' && $p4->stockMovements()->count() === 1, 'Idempotency did not prevent duplicate movement.');
    auditAssert(count(array_unique(array_column($report['stock_duplicate_operation']['results'], 'movement_id'))) === 1, 'Duplicate operation returned different movements.');
    try {
        DB::table('stock_balances')->where('product_id', $p4->id)->update(['quantity_on_hand' => '-1.000']);
        throw new RuntimeException('Database allowed negative stock.');
    } catch (QueryException) {
        auditAssert($p4->stockBalance()->sole()->quantity_on_hand === '2.000', 'Constraint failure corrupted stock.');
        $report['stock_database_constraints'] = 'passed';
    }
    $p5 = $stockProduct();
    $stock->perform($actor, 'entry', $stockData(['product_id' => $p5->id, 'quantity' => '5']));
    $failureOrder = $stockOrder($p5);
    DB::unprepared("CREATE TRIGGER audit_stock_failure BEFORE INSERT ON stock_movements FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Stock audit failure'");
    try {
        try {
            $stock->perform($actor, 'reserve', $stockData(['product_id' => $p5->id, 'quantity' => '3', 'quote_item_id' => $failureOrder->quotes()->first()->items()->value('id')]), $failureOrder);
            throw new RuntimeException('Stock trigger did not fail.');
        } catch (QueryException) {
            auditAssert($p5->stockBalance()->sole()->quantity_reserved === '0.000' && $failureOrder->stockReservations()->count() === 0, 'Stock failure did not roll back.');
            $report['stock_failure_rollback'] = 'passed';
        }
    } finally {
        DB::unprepared('DROP TRIGGER audit_stock_failure');
    }
    // Financial races: independent connections must all reach a real InnoDB lock wait.
    (new FinancialCategorySeeder)->run();
    $finance = app(FinancialService::class);
    $account = function (string $type = 'receivable') use ($actor, $finance) {
        return $finance->save($actor, ['type' => $type, 'customer_id' => $type === 'receivable' ? Customer::factory()->create()->id : null,
            'financial_category_id' => FinancialCategory::where('type', $type)->value('id'), 'description' => 'Isolated financial audit', 'counterparty' => 'Isolated supplier',
            'amount' => '100.00', 'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'reason' => 'Isolated audit', 'confirmed' => true, 'operation_key' => (string) Str::uuid()]);
    };
    $payment = fn (string $amount = '70.00') => ['amount' => $amount, 'payment_method' => 'pix', 'occurred_at' => now()->format('Y-m-d\TH:i'), 'notes' => 'Isolated audit', 'confirmed' => true, 'operation_key' => (string) Str::uuid()];
    $job = fn (FinancialAccount $a, array $data) => [...$baseJob, 'operation' => 'finance', 'account' => $a->id, 'data' => $data];
    foreach (['receivable', 'payable'] as $type) {
        $a = $account($type);
        $report['finance_concurrent_'.$type] = race([$job($a, $payment()), $job($a, $payment())], $database, $directory, financialAccountId: $a->id);
        auditAssert($a->refresh()->settled_cents === 7000 && $a->entries()->count() === 1, 'Concurrent settlement exceeded pending balance.');
        auditAssert(count(array_filter($report['finance_concurrent_'.$type]['results'], fn ($r) => $r['outcome'] === 'rejected')) === 1, 'Exactly one competing settlement must be rejected.');
    }
    $a = $account();
    $duplicate = $job($a, $payment('30.00'));
    $report['finance_duplicate_submission'] = race([$duplicate, $duplicate], $database, $directory, financialAccountId: $a->id);
    auditAssert($a->refresh()->settled_cents === 3000 && $a->entries()->count() === 1 && count(array_unique(array_column($report['finance_duplicate_submission']['results'], 'financial_id'))) === 1, 'Duplicate receipt was not idempotent.');
    $original = $a->entries()->sole();
    $reverse1 = [...$job($a, $payment()), 'original' => $original->id];
    $reverse2 = [...$job($a, $payment()), 'original' => $original->id];
    $report['finance_duplicate_reversal'] = race([$reverse1, $reverse2], $database, $directory, financialAccountId: $a->id);
    auditAssert($a->refresh()->settled_cents === 0 && $original->reversal()->count() === 1, 'Concurrent reversal duplicated refund.');
    $a = $account();
    $discount = [...$baseJob, 'operation' => 'finance_discount', 'account' => $a->id, 'data' => ['discount' => '50.00', 'confirmed' => true, 'reason' => 'Isolated administrative discount']];
    $report['finance_receipt_vs_discount'] = race([$job($a, $payment('70.00')), $discount], $database, $directory, financialAccountId: $a->id);
    $a->refresh();
    auditAssert($a->settled_cents <= $a->net_cents && $a->balance() >= 0, 'Concurrent discount undercut settlement.');
    $o = $open();
    DB::table('service_orders')->where('id', $o->id)->update(['status' => 'approved']);
    $o->quotes()->create(['version' => 1, 'subtotal' => '100.00', 'discount' => '0.00', 'total' => '100.00', 'status' => 'approved', 'prepared_by' => $actor->id]);
    $sync = [...$baseJob, 'operation' => 'finance_sync', 'order' => $o->id, 'data' => []];
    $report['finance_duplicate_os_obligation'] = race([$sync, $sync], $database, $directory, $o->id);
    auditAssert($o->financialAccount()->count() === 1 && count(array_unique(array_column($report['finance_duplicate_os_obligation']['results'], 'financial_id'))) === 1, 'Concurrent integration duplicated OS account.');
    $a = $account();
    DB::unprepared("CREATE TRIGGER audit_financial_failure BEFORE INSERT ON financial_histories FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Financial audit failure'");
    try {
        try {
            $finance->record($actor, $a, $payment());
            throw new RuntimeException('Financial trigger did not fail.');
        } catch (QueryException) {
            auditAssert($a->refresh()->settled_cents === 0 && $a->entries()->count() === 0, 'Financial rollback left partial ledger or balance.');
            $report['finance_failure_rollback'] = 'passed';
        }
    } finally {
        DB::unprepared('DROP TRIGGER audit_financial_failure');
    }
    try {
        DB::table('financial_accounts')->where('id', $a->id)->update(['settled_cents' => 10001]);
        throw new RuntimeException('Financial constraint accepted excess.');
    } catch (QueryException) {
        $report['finance_database_constraints'] = 'passed';
    }
    $immutable = FinancialEntry::firstOrFail();
    try {
        DB::table('financial_entries')->where('id', $immutable->id)->delete();
        throw new RuntimeException('Financial ledger could be deleted.');
    } catch (QueryException) {
        auditAssert(FinancialEntry::whereKey($immutable->id)->exists(), 'Financial ledger was lost.');
        $report['finance_immutable_ledger'] = 'passed';
    }
    $expectedCash = 0;
    foreach (FinancialEntry::with('account')->get() as $cashEntry) {
        $direction = ($cashEntry->account->type === 'receivable' ? 1 : -1) * ($cashEntry->kind === 'settlement' ? 1 : -1);
        $expectedCash += $direction * $cashEntry->amount_cents;
    }
    $cash = FinancialQueries::cash(['period' => 'today']);
    auditAssert($cash['balance'] === $expectedCash && $cash['accumulated'] === $expectedCash, 'MariaDB financial cash aggregation differs from immutable ledger.');
    $report['finance_cash_aggregation'] = 'passed';
    $team = app(TeamAssignments::class);
    $techOne = User::factory()->create(['role' => 'technician']);
    $techTwo = User::factory()->create(['role' => 'technician']);
    $eventOrder = $open();
    $team->assign($eventOrder, $actor, ['assigned_technician_id' => $techOne->id, 'assignment_version' => $eventOrder->assignment_version, 'notes' => 'Initial event assignee']);
    $eventOrder->refresh()->forceFill(['status' => 'quality_check', 'quality_cycle' => 1, 'solution_description' => 'Verified repair'])->save();
    $eventOrder->qualityChecks()->create(['checked_by' => $actor->id, 'procedures' => 'Functional inspection', 'result' => 'passed', 'quality_cycle' => 1, 'checked_at' => now()]);
    $completeJob = [...$baseJob, 'operation' => 'transition', 'order' => $eventOrder->id, 'data' => ['status' => 'completed', 'final_result' => 'Verified result']];
    $transferJob = [...$baseJob, 'operation' => 'team_assign', 'order' => $eventOrder->id, 'data' => ['assigned_technician_id' => $techTwo->id, 'assignment_version' => $eventOrder->assignment_version, 'notes' => 'Transfer concurrent with completion']];
    $report['report_completion_vs_transfer'] = race([$completeJob, $transferJob], $database, $directory, $eventOrder->id);
    $eventOrder->refresh();
    $completionHistory = $eventOrder->statusHistories()->where('event_type', 'transition')->where('new_status', 'completed')->value('id');
    $transferHistory = $eventOrder->statusHistories()->where('event_type', 'assigned')->max('id');
    $expectedAssignee = $completionHistory < $transferHistory ? $techOne->id : $techTwo->id;
    auditAssert((int) DB::table('service_order_assignments')->where('id', $eventOrder->completed_assignment_id)->value('technician_id') === $expectedAssignee, 'Completion fact differs from serialized event ordering.');
    $teamOrder = $open();
    $assignData = fn ($order, $tech) => ['assigned_technician_id' => $tech?->id, 'assignment_version' => $order->fresh()->assignment_version, 'notes' => 'Isolated assignment audit'];
    $assignmentJob = fn ($order, $tech) => [...$baseJob, 'operation' => 'team_assign', 'order' => $order->id, 'data' => $assignData($order, $tech)];
    $report['team_conflicting_assignments'] = race([$assignmentJob($teamOrder, $techOne), $assignmentJob($teamOrder, $techTwo)], $database, $directory, $teamOrder->id);
    auditAssert($teamOrder->assignments()->count() === 1 && $teamOrder->refresh()->assignment_version === 1 && $teamOrder->assignments()->whereNotNull('active_service_order_id')->count() === 1, 'Conflicting assignment overwrote history or accepted stale version.');
    auditAssert(count(array_filter($report['team_conflicting_assignments']['results'], fn ($r) => $r['outcome'] === 'rejected')) === 1, 'One conflicting assignment must be rejected.');
    $report['team_transfer_vs_removal'] = race([$assignmentJob($teamOrder, $teamOrder->assigned_technician_id === $techOne->id ? $techTwo : $techOne), $assignmentJob($teamOrder, null)], $database, $directory, $teamOrder->id);
    auditAssert($teamOrder->assignments()->count() === 2 && $teamOrder->assignments()->whereNotNull('active_service_order_id')->count() <= 1, 'Transfer/removal created conflicting current assignments.');
    $saveData = fn ($user, $extra = []) => ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value, 'is_active' => true, 'status' => 'active', 'employee_code' => $user->employee->employee_code, 'confirmed' => true, 'reason' => 'Isolated access audit', ...$extra];
    $techThree = User::factory()->create(['role' => 'technician']);
    $specialty = TechnicalSpecialty::create(['name' => 'Isolated technical specialty', 'is_active' => true]);
    $teamOrder = $open();
    $deactivation = [...$baseJob, 'operation' => 'team_save', 'target' => $techThree->id, 'data' => $saveData($techThree, ['is_active' => false, 'is_available' => true, 'specialty_ids' => [$specialty->id]])];
    $report['team_assignment_vs_deactivation'] = race([$assignmentJob($teamOrder, $techThree), $deactivation], $database, $directory, teamUserId: $techThree->id);
    auditAssert(! $techThree->refresh()->is_active, 'Concurrent staff deactivation was lost.');
    auditAssert($teamOrder->assignments()->count() <= 1, 'Deactivation race duplicated history.');
    $freshOrder = $open();
    try {
        $team->assign($freshOrder, $actor, $assignData($freshOrder, $techThree));
        throw new RuntimeException('Inactive technician accepted new work.');
    } catch (ValidationException) {
        $report['team_inactive_assignment_blocked'] = 'passed';
    }
    $roleTech = User::factory()->create(['role' => 'technician']);
    $roleAdmin = User::factory()->create(['role' => 'admin']);
    $roleOrder = $open();
    $roleJob = ['actor' => $roleAdmin->id, 'operation' => 'team_save', 'target' => $roleTech->id, 'data' => $saveData($roleTech, ['role' => 'finance'])];
    $report['team_assignment_vs_role_change'] = race([$assignmentJob($roleOrder, $roleTech), $roleJob], $database, $directory, teamUserId: $roleTech->id);
    $roleTech->refresh();
    $roleOrder->refresh();
    auditAssert(($roleTech->role->value === 'finance' && $roleOrder->assigned_technician_id === null) || ($roleTech->role->value === 'technician' && $roleOrder->assigned_technician_id === $roleTech->id), 'Concurrent role change left active work assigned to a non-technician.');
    $failureOrder = $open();
    $team->assign($failureOrder, $actor, $assignData($failureOrder, $techOne));
    $version = $failureOrder->fresh()->assignment_version;
    DB::unprepared("CREATE TRIGGER audit_team_failure BEFORE INSERT ON service_order_assignments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Assignment audit failure'");
    try {
        try {
            $team->assign($failureOrder, $actor, $assignData($failureOrder, $techTwo));
            throw new RuntimeException('Team trigger did not fail.');
        } catch (QueryException) {
            auditAssert($failureOrder->fresh()->assigned_technician_id === $techOne->id && $failureOrder->fresh()->assignment_version === $version && $failureOrder->assignments()->sole()->ended_at === null, 'Assignment failure did not roll back pointer, version and interval.');
            $report['team_assignment_rollback'] = 'passed';
        }
    } finally {
        DB::unprepared('DROP TRIGGER audit_team_failure');
    }
    try {
        DB::table('service_order_assignments')->where('service_order_id', $failureOrder->id)->update(['notes' => 'Tamper']);
        throw new RuntimeException('Assignment history could be changed.');
    } catch (QueryException) {
        $report['team_immutable_history'] = 'passed';
    }
    $adminOne = User::factory()->create(['role' => 'admin']);
    $adminTwo = User::factory()->create(['role' => 'admin']);
    DB::table('users')->where('role', 'admin')->whereNotIn('id', [$adminOne->id, $adminTwo->id])->update(['role' => 'viewer']);
    $securityJob = fn ($user) => ['actor' => $user->id, 'operation' => 'team_save', 'target' => $user->id, 'data' => $saveData($user, ['is_active' => false])];
    $report['team_last_admin_protection'] = race([$securityJob($adminOne), $securityJob($adminTwo)], $database, $directory, teamSecurity: true);
    auditAssert(User::where('role', 'admin')->where('is_active', true)->count() === 1, 'Concurrent deactivation removed last active administrator.');
    $eventAssignmentsMigration = require database_path('migrations/2026_12_08_000015_record_order_event_assignments.php');
    $eventAssignmentsMigration->down();
    $assignmentKeyMigration = require database_path('migrations/2026_12_08_000014_enforce_assignment_active_key.php');
    $assignmentKeyMigration->down();
    $teamMigration = require database_path('migrations/2026_12_08_000013_create_team_tables.php');
    $teamMigration->down();
    $report['team_migration_rollback'] = 'passed';
    $financialMigration = require database_path('migrations/2026_12_08_000012_create_financial_tables.php');
    $financialMigration->down();
    $report['finance_migration_rollback'] = 'passed';
    $stockMigration = require database_path('migrations/2026_12_08_000011_create_stock_tables.php');
    $stockMigration->down();
    $report['stock_migration_rollback'] = 'passed';
    $snapshotsMigration = require database_path('migrations/2026_12_08_000010_add_catalog_snapshots_to_quote_items.php');
    $catalogMigration = require database_path('migrations/2026_12_08_000009_create_service_product_catalogs.php');
    $snapshotsMigration->down();
    $catalogMigration->down();
    auditAssert((array) $legacyBefore === (array) DB::table('service_order_quote_items')->where('id', $legacyItem->id)->first($legacyColumns), 'Catalog rollback changed legacy quote values.');
    $report['catalog_migration_rollback'] = 'passed';
    $report['outcome'] = 'passed';
} catch (Throwable $exception) {
    $report['outcome'] = 'failed';
    $report['error'] = $exception::class;
    $report['message'] = $exception instanceof RuntimeException ? $exception->getMessage() : 'Integration failed; no database credentials or SQL details are emitted.';
} finally {
    DB::disconnect('os_audit');
    if ($created && preg_match('/^os_audit_\d{14}_[a-f0-9]{12}$/D', $database)) {
        $admin->statement('DROP DATABASE `'.$database.'`');
        $report['isolated_database_removed'] = true;
    }
    $report['artifacts'] = $directory;
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
exit(($report['outcome'] ?? '') === 'passed' ? 0 : 1);
