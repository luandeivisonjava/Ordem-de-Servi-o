<?php

namespace Tests\Feature;

use App\Services\Reports\ReportPdf;
use App\Support\ReportSnapshot;
use App\Support\ReportTable;
use App\Support\ReportTemporaryFiles;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ReportTemporaryCleanupTest extends TestCase
{
    private string $originalStorage;

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalStorage = storage_path();
        $this->sandbox = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'report-cleanup-test-'.bin2hex(random_bytes(8));
        mkdir($this->sandbox, 0700);
        $this->app->useStoragePath($this->sandbox);
        config(['reports.temporary_retention_seconds' => 3600]);
        Log::spy();
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->originalStorage);
        (new Filesystem)->deleteDirectory($this->sandbox);
        parent::tearDown();
    }

    private function abandoned(string $kind = 'pdf', int $age = 7200): string
    {
        $workspace = ReportTemporaryFiles::create($kind);
        $root = dirname($workspace->directory);
        $workspace->close();
        $directory = $root.'/generation-'.bin2hex(random_bytes(16));
        mkdir($directory, 0700);
        file_put_contents($directory.'/.lease', '');
        file_put_contents($directory.'/temporary.bin', 'private fixture');
        touch($directory.'/.lease', time() - $age);

        return $directory;
    }

    public function test_expired_snapshot_and_pdf_workspaces_are_removed_idempotently(): void
    {
        $pdf = $this->abandoned();
        $snapshot = $this->abandoned('snapshot');
        $this->assertSame(['removed' => 2, 'preserved' => 0, 'failed' => 0], ReportTemporaryFiles::cleanup());
        $this->assertDirectoryDoesNotExist($pdf);
        $this->assertDirectoryDoesNotExist($snapshot);
        $this->assertSame(['removed' => 0, 'preserved' => 0, 'failed' => 0], ReportTemporaryFiles::cleanup());
    }

    public function test_recent_workspace_is_preserved_and_retention_is_configurable(): void
    {
        $directory = $this->abandoned(age: 600);
        $this->assertSame(1, ReportTemporaryFiles::cleanup()['preserved']);
        $this->assertFileExists($directory.'/temporary.bin');
        config(['reports.temporary_retention_seconds' => 300]);
        $this->assertSame(1, ReportTemporaryFiles::cleanup()['removed']);
    }

    public function test_active_workspace_is_preserved_even_when_expired(): void
    {
        $workspace = ReportTemporaryFiles::create('pdf');
        try {
            file_put_contents($workspace->directory.'/part.pdf', 'active');
            touch($workspace->directory.'/.lease', time() - 7200);
            $this->assertSame(1, ReportTemporaryFiles::cleanup()['preserved']);
            $this->assertFileExists($workspace->directory.'/part.pdf');
        } finally {
            $workspace->close();
        }
        $this->assertDirectoryDoesNotExist($workspace->directory);
    }

    public function test_unmanaged_files_and_files_outside_authorized_roots_are_preserved(): void
    {
        $directory = $this->abandoned();
        $outside = $this->sandbox.'/user-document.pdf';
        $legacy = dirname($directory).'/pdf-part-legacy';
        file_put_contents($outside, 'permanent');
        file_put_contents($legacy, 'unleased legacy');
        touch($outside, time() - 7200);
        touch($legacy, time() - 7200);
        ReportTemporaryFiles::cleanup();
        $this->assertFileExists($outside);
        $this->assertFileExists($legacy);
        $this->expectException(\InvalidArgumentException::class);
        ReportTemporaryFiles::create('../public');
    }

    public function test_cleanup_rejects_links_instead_of_following_them(): void
    {
        $directory = $this->abandoned();
        $outside = $this->sandbox.'/outside';
        mkdir($outside);
        file_put_contents($outside.'/original.pdf', 'permanent');
        $redirect = $directory.'/redirect';
        $junction = false;
        if (! @symlink($outside, $redirect)) {
            if (PHP_OS_FAMILY !== 'Windows') {
                $this->markTestSkipped('Symbolic links unavailable.');
            }
            $process = new Process(['cmd.exe', '/d', '/c', 'mklink', '/J', str_replace('/', '\\', $redirect), str_replace('/', '\\', $outside)]);
            $process->run();
            if (! $process->isSuccessful()) {
                $this->markTestSkipped('Symbolic links and junctions unavailable.');
            }
            $junction = true;
        }
        try {
            $this->assertSame(1, ReportTemporaryFiles::cleanup()['failed']);
            $this->assertFileExists($outside.'/original.pdf');
        } finally {
            $junction ? @rmdir($redirect) : @unlink($redirect);
        }
    }

    public function test_permission_failure_is_sanitized_and_retryable(): void
    {
        $directory = $this->abandoned();
        $files = \Mockery::mock(Filesystem::class)->makePartial();
        $files->shouldReceive('delete')->once()->with($directory.'/temporary.bin')->andReturn(false);
        $this->app->instance(Filesystem::class, $files);
        $this->assertSame(1, ReportTemporaryFiles::cleanup()['failed']);
        $this->assertFileExists($directory.'/temporary.bin');
        Log::shouldHaveReceived('warning')->once()->with('Report temporary cleanup failed.', ['reason' => 'private_workspace_unavailable']);
        $this->app->instance(Filesystem::class, new Filesystem);
        $this->assertSame(1, ReportTemporaryFiles::cleanup()['removed']);
    }

    public function test_cleanup_does_not_interfere_with_real_pdf_rendering_or_snapshot_reading(): void
    {
        $table = new ReportTable(DB::query()->selectRaw("1 as _report_id, 'Preservado' as description"), ['description' => ['Descrição']]);
        $table->cursorKeys = ['_report_id' => 'asc'];
        $snapshot = ReportSnapshot::freeze(fn () => $table, 'Limpeza durante geração', pdf: true);
        $invocations = 0;
        view()->composer('reports.pdf.document', function () use (&$invocations) {
            $invocations++;
            foreach (glob(storage_path('app/private/*/generation-*/.lease')) as $lock) {
                touch($lock, time() - 7200);
            }
            $result = ReportTemporaryFiles::cleanup();
            $this->assertSame(0, $result['removed']);
            $this->assertGreaterThanOrEqual(2, $result['preserved']);
        });
        try {
            $bytes = app(ReportPdf::class)->render($snapshot);
            $this->assertStringStartsWith('%PDF-', $bytes);
            $this->assertSame(1, $invocations);
            $this->assertSame('Preservado', iterator_to_array($snapshot->rows())[0]->description);
        } finally {
            $snapshot->close();
        }
        $this->assertSame([], glob(storage_path('app/private/*/generation-*')));
    }

    public function test_lease_from_another_process_is_respected(): void
    {
        $directory = $this->abandoned();
        $process = new Process([PHP_BINARY, '-r', '$h=fopen($argv[1],"r+b");flock($h,LOCK_EX);echo "locked";fflush(STDOUT);sleep(30);', $directory.'/.lease']);
        $process->start();
        try {
            $process->waitUntil(fn ($type, $output) => str_contains($output, 'locked'));
            $this->assertSame(1, ReportTemporaryFiles::cleanup()['preserved']);
            $this->assertFileExists($directory.'/temporary.bin');
        } finally {
            $process->stop(0);
        }
        $this->assertSame(1, ReportTemporaryFiles::cleanup()['removed']);
    }

    public function test_parallel_cleaners_are_safe(): void
    {
        $directory = $this->abandoned();
        $code = 'require $argv[1]."/vendor/autoload.php";$app=require $argv[1]."/bootstrap/app.php";$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$app->useStoragePath($argv[2]);config(["logging.default"=>"stderr"]);echo json_encode(App\Support\ReportTemporaryFiles::cleanup());';
        $processes = [new Process([PHP_BINARY, '-r', $code, base_path(), $this->sandbox]), new Process([PHP_BINARY, '-r', $code, base_path(), $this->sandbox])];
        foreach ($processes as $process) {
            $process->start();
        }
        $removed = 0;
        foreach ($processes as $process) {
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(0, $result['failed']);
            $removed += $result['removed'];
        }
        $this->assertSame(1, $removed);
        $this->assertDirectoryDoesNotExist($directory);
    }

    public function test_command_is_scheduled_every_ten_minutes(): void
    {
        $events = app(Schedule::class)->events();
        $event = collect($events)->first(fn ($event) => str_contains($event->command ?? '', 'reports:clean-temporary'));
        $this->assertNotNull($event);
        $this->assertSame('*/10 * * * *', $event->expression);
        $this->artisan('reports:clean-temporary')->assertSuccessful();
    }
}
