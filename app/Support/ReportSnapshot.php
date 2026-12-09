<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportSnapshot
{
    public array $columns = [];

    public array $metrics = [];

    public array $charts = [];

    public array $appendices = [];

    public string $note = '';

    public int $count = 0;

    public string $title;

    public array $filters;

    public string $generatedAt;

    private string $path;

    private ReportTemporaryFiles $temporary;

    public static function capture(User $user, string $section, array $filters, bool $pdf = false): self
    {
        abort_unless(ReportAccess::allows($user, $section), 403);
        $period = FinancialQueries::period($filters);
        $queryFilters = [...$filters, 'period' => 'custom', 'from' => $period[0]->toDateString(), 'until' => $period[1]->toDateString()];

        return self::freeze(function () use ($user, $section, $queryFilters) {
            return ReportQueries::table(ReportAccess::freshActor($user), $section, $queryFilters);
        }, ReportAccess::SECTIONS[$section], [...Arr::except($filters, ['from', 'until', 'page', 'per_page']), 'period' => $filters['period'] ?? 'month', 'from' => $period[0]->toDateString(), 'until' => $period[1]->toDateString()], $pdf);
    }

    public static function read(callable $callback): mixed
    {
        if (DB::getDriverName() === 'mysql' && DB::transactionLevel() === 0) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            DB::statement('SET TRANSACTION READ ONLY');
        }

        return DB::transaction($callback);
    }

    public static function freeze(callable $factory, string $title, array $filters = [], bool $pdf = false): self
    {
        $s = new self;
        $s->title = $title;
        $s->filters = $filters;
        $s->generatedAt = now()->format('d/m/Y H:i:s').' '.config('app.timezone');
        $s->temporary = ReportTemporaryFiles::create('snapshot');
        $s->path = $s->temporary->directory.'/snapshot.ndjson';
        $handle = fopen($s->path, 'wb');
        chmod($s->path, 0600);
        $start = microtime(true);
        $limit = (int) config($pdf ? 'reports.max_pdf_rows' : 'reports.max_export_rows');
        try {
            self::read(function () use ($factory, $s, $handle, $start, $limit, $pdf) {
                $table = $factory();
                $s->columns = $table->columns;
                $s->metrics = $table->metrics;
                $s->charts = $table->charts;
                $s->note = $table->note;
                foreach (ReportRows::iterate($table) as $row) {
                    if (++$s->count > $limit || microtime(true) - $start > (int) config('reports.capture_seconds')) {
                        throw ValidationException::withMessages(['report' => 'Restrinja os filtros: o relatório excedeu o limite de geração.']);
                    }
                    fwrite($handle, json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n");
                }
                foreach ($table->appendices as $title => $appendix) {
                    $s->appendices[] = self::freeze(fn () => $appendix, $title, ['scope' => 'Histórico integral desta conta'], $pdf);
                }
            });
        } catch (\Throwable $e) {
            fclose($handle);
            $s->close();
            throw $e;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        return $s;
    }

    public function rows(): \Generator
    {
        $file = fopen($this->path, 'rb');
        try {
            while (($line = fgets($file)) !== false) {
                yield json_decode($line, false, 512, JSON_THROW_ON_ERROR);
            }
        } finally {
            fclose($file);
        }
    }

    public function close(): void
    {
        foreach ($this->appendices as $appendix) {
            $appendix->close();
        }
        if (isset($this->temporary)) {
            $this->temporary->close();
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
