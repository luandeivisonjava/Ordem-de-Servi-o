<?php

// Explicit, disposable SQLite-memory benchmark. Never migrates an existing database.
use App\Models\Equipment;
use App\Models\User;
use App\Services\Reports\ReportPdf;
use App\Services\ServiceOrders\OrderWorkflow;
use App\Support\ReportSnapshot;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

if (($argv[1] ?? '') !== '--run-memory') {
    fwrite(STDERR, "Usage: php tests/Integration/report-pdf-performance.php --run-memory [1..5000]\n");
    exit(2);
}
$size = filter_var($argv[2] ?? '500', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
if (! $size) {
    exit(2);
}
putenv('APP_ENV=testing');
putenv('LOG_CHANNEL=stderr');
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null, 'cache.default' => 'array', 'session.driver' => 'array', 'mail.default' => 'array']);
DB::purge('sqlite');
if (DB::connection()->getDatabaseName() !== ':memory:') {
    throw new RuntimeException('Memory isolation failed.');
}
Artisan::call('migrate', ['--force' => true]);
Carbon::setTestNow('2026-12-08 14:00:00');
$admin = User::factory()->create(['role' => 'admin']);
$equipment = Equipment::factory()->create(['name' => 'Equipamento de ensaio']);
$o = app(OrderWorkflow::class)->open($admin, ['customer_id' => $equipment->customer_id, 'equipment_id' => $equipment->id, 'reported_problem' => 'Ensaio isolado', 'priority' => 'normal', 'service_type' => 'repair']);
$template = $o->getAttributes();
unset($template['id']);
for ($start = 1; $start < $size; $start += 100) {
    $batch = [];
    for ($i = $start; $i < min($size, $start + 100); $i++) {
        $batch[] = [...$template, 'order_number' => 'PERF-'.str_pad((string) $i, 6, '0', STR_PAD_LEFT)];
    }DB::table('service_orders')->insert($batch);
}unset($batch);
gc_collect_cycles();
memory_reset_peak_usage();
$baseline = memory_get_usage(true);
$started = microtime(true);
$snapshot = ReportSnapshot::capture($admin, 'orders', [], true);
$captureMs = round((microtime(true) - $started) * 1000, 2);
$renderStart = microtime(true);
try {
    $bytes = app(ReportPdf::class)->render($snapshot);
    $path = sys_get_temp_dir().'/report-pdf-validation/performance-'.$size.'.pdf';
    file_put_contents($path, $bytes);
    echo json_encode(['rows' => $snapshot->count, 'captureMs' => $captureMs, 'renderMs' => round((microtime(true) - $renderStart) * 1000, 2), 'peakBytes' => memory_get_peak_usage(true), 'additionalPeakBytes' => memory_get_peak_usage(true) - $baseline, 'bytes' => strlen($bytes), 'memoryLimit' => ini_get('memory_limit'), 'file' => $path], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} finally {
    $snapshot->close();
    Carbon::setTestNow();
}
