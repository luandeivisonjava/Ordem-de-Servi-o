<?php

// Opt-in dialect/precision integration. All migrations and fixtures use an exclusive schema.
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\FinancialCategory;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\Finance\FinancialService;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Support\ReportAccess;
use App\Support\ReportQueries;
use App\Support\ReportSnapshot;
use App\Support\ReportTable;
use Database\Seeders\FinancialCategorySeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (($argv[1] ?? '') !== '--run-isolated') {
    fwrite(STDERR, "Usage: php tests/Integration/reports-mysql.php --run-isolated\n");
    exit(2);
}
$database = 'reports_audit_'.date('YmdHis').'_'.bin2hex(random_bytes(6));
$source = config('database.connections.mysql');
if (! preg_match('/^reports_audit_\d{14}_[a-f0-9]{12}$/D', $database) || $database === $source['database']) {
    throw new RuntimeException('Invalid isolated database.');
}
config(['database.connections.reports_admin' => [...$source, 'database' => 'information_schema', 'url' => null]]);
$adminConnection = DB::connection('reports_admin');
$created = false;
$report = ['outcome' => 'failed', 'removed' => false];
$assert = function (bool $value, string $message): void {
    if (! $value) {
        throw new RuntimeException($message);
    }
};
try {
    $adminConnection->statement("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    config(['database.default' => 'reports_audit', 'database.connections.reports_audit' => [...$source, 'database' => $database, 'url' => null, 'engine' => 'InnoDB']]);
    DB::purge('reports_audit');
    $assert(DB::connection()->getDatabaseName() === $database, 'Isolation check failed.');
    Artisan::call('migrate', ['--force' => true]);
    Carbon::setTestNow('2026-11-01 10:00:00');
    $admin = User::factory()->create(['role' => 'admin']);
    $tech = User::factory()->create(['role' => 'technician']);
    $equipment = Equipment::factory()->create();
    $order = app(OrderWorkflow::class)->open($admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'assigned_technician_id' => $tech->id, 'reported_problem' => 'Isolated integration', 'priority' => 'normal', 'service_type' => 'repair']);
    Carbon::setTestNow('2026-12-08 14:00:00');
    $order->forceFill(['completed_at' => '2026-12-06 12:00:00', 'delivered_at' => '2026-12-07 12:00:00', 'status' => 'delivered'])->save();
    $originalCustomer = $order->customer_id;
    $equipment->update(['customer_id' => Customer::factory()->create()->id]);
    $product = Product::create(['product_category_id' => ProductCategory::create(['name' => 'Isolated', 'is_active' => true])->id, 'code' => 'AUDIT-1', 'name' => 'Fractional', 'unit_of_measure' => 'M', 'reference_cost' => '1.00', 'sale_price' => '2.00', 'is_active' => true]);
    DB::table('stock_balances')->insert(['product_id' => $product->id, 'quantity_on_hand' => '10000000000.123', 'quantity_reserved' => '0.023', 'minimum_quantity' => '10000000000.101']);
    (new FinancialCategorySeeder)->run();
    $finance = app(FinancialService::class);
    $account = $finance->save($admin, ['type' => 'receivable', 'customer_id' => $originalCustomer, 'financial_category_id' => FinancialCategory::where('type', 'receivable')->value('id'), 'description' => 'Isolated high precision', 'amount' => '999999999999.99', 'issued_on' => '2026-11-01', 'due_on' => '2026-12-05', 'confirmed' => true, 'reason' => 'Isolated fixture', 'operation_key' => (string) Str::uuid()]);
    $finance->record($admin, $account, ['amount' => '999999999999.98', 'payment_method' => 'pix', 'occurred_at' => '2026-12-08T10:00', 'notes' => 'Isolated settlement', 'confirmed' => true, 'operation_key' => (string) Str::uuid()]);
    DB::statement('SET SESSION TRANSACTION READ ONLY');
    DB::beginTransaction();
    try {
        foreach (array_keys(ReportAccess::SECTIONS) as $section) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $table = ReportQueries::table($admin, $section, []);
            $rows = $table->query->paginate(15);
            foreach ($rows as $row) {
                foreach ($table->columns as $key => $column) {
                    ReportTable::cell($row, $key, $column);
                }
            }
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            foreach ($queries as $query) {
                $assert((bool) preg_match('/^select\b/i', $query['query']), 'A report attempted a mutation.');
            }
            $report['sections'][$section] = ['rows' => $rows->total(), 'queries' => count($queries)];
        }
        $assert(ReportQueries::table($admin, 'overview', [])->metrics['Conclusões no período'] === '1', 'Completion date mismatch.');
        $assert(ReportQueries::table($admin, 'orders', ['date_basis' => 'completed_at'])->query->count() === 1, 'Event filter mismatch.');
        $assert(ReportQueries::table($admin, 'stock', [])->query->sole()->available === 10000000000100, 'Fractional precision mismatch.');
        $assert(ReportQueries::table($admin, 'financial', [])->metrics['Recebimentos líquidos de estornos'] === 'R$ 999.999.999.999,98', 'Integer cash mismatch.');
        $assert((int) ReportQueries::table($admin, 'accounts', [])->query->sole()->balance_cents === 1, 'One-cent residual mismatch.');
        $assert((int) ReportQueries::table($admin, 'team', [])->query->sole()->completed_orders === 1, 'Historical assignment mismatch.');
        $assert(ReportQueries::table($admin, 'customers', ['period' => 'previous_month', 'customer_id' => $originalCustomer])->query->paginate(15)->total() === 1, 'Historical customer mismatch.');
        $assert(ReportQueries::table($tech, 'orders', ['date_basis' => 'completed_at'])->query->count() === 1, 'Technician scope mismatch.');
        $report['server'] = DB::selectOne('SELECT VERSION() AS version')->version;
    } finally {
        DB::rollBack();
    }
    DB::statement('SET SESSION TRANSACTION READ WRITE');
    $template = $order->getAttributes();
    unset($template['id']);
    $template = [...$template, 'status' => 'open', 'created_at' => '2026-12-08 12:00:00', 'completed_at' => null, 'delivered_at' => null];
    for ($i = 0; $i < 503; $i++) {
        DB::table('service_orders')->insert([...$template, 'order_number' => 'KEYSET-MYSQL-'.$i]);
    }
    config(['database.connections.reports_writer' => config('database.connections.reports_audit')]);
    $writer = DB::connection('reports_writer');
    $assert($writer->getDatabaseName() === $database, 'Writer isolation mismatch.');
    $inserted = false;
    DB::listen(function ($event) use (&$inserted, $writer, $template) {
        if (! $inserted && $event->connectionName === 'reports_audit' && str_contains($event->sql, 'limit 500')) {
            $inserted = true;
            $writer->table('service_orders')->insert([...$template, 'order_number' => 'LATE-MYSQL']);
            $writer->table('service_orders')->where('order_number', 'KEYSET-MYSQL-0')->update(['created_at' => '2026-11-01 10:00:00']);
        }
    });
    $snapshot = ReportSnapshot::capture($admin, 'orders', [], false);
    $numbers = [];
    foreach ($snapshot->rows() as $row) {
        $numbers[] = $row->order_number;
    }
    $assert($snapshot->count === 503 && count(array_unique($numbers)) === 503 && ! in_array('LATE-MYSQL', $numbers, true) && in_array('KEYSET-MYSQL-0', $numbers, true), 'Repeatable snapshot/keyset lost or duplicated rows.');
    $snapshot->close();
    $report['snapshot_concurrent_insert_update'] = ['connections' => 2, 'rows' => 503, 'duplicates' => 0, 'newInsertExcluded' => true, 'preUpdateStatePreserved' => true];
    DB::disconnect('reports_writer');
    $report['outcome'] = 'passed';
} catch (Throwable $exception) {
    $report['error'] = ['type' => $exception::class, 'message' => $exception instanceof QueryException ? $exception->getPrevious()?->getMessage() : $exception->getMessage()];
} finally {
    Carbon::setTestNow();
    DB::disconnect('reports_audit');
    if ($created) {
        $adminConnection->statement("DROP DATABASE `$database`");
        $report['removed'] = true;
    }
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
exit($report['outcome'] === 'passed' ? 0 : 1);
