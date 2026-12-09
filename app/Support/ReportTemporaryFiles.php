<?php

namespace App\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;

class ReportTemporaryFiles
{
    private const ROOTS = ['snapshot' => 'report-temporary', 'pdf' => 'report-pdf-cache'];

    private $lease;

    private bool $closed = false;

    private function __construct(public readonly string $directory, private readonly string $kind) {}

    public static function create(string $kind): self
    {
        $root = self::root($kind);
        $guard = self::guard($root);
        try {
            $directory = $root.'/generation-'.bin2hex(random_bytes(16));
            if (! @mkdir($directory, 0700)) {
                throw new \RuntimeException('Private report workspace unavailable.');
            }
            $workspace = new self($directory, $kind);
            $workspace->lease = @fopen($directory.'/.lease', 'x+b');
            if (! $workspace->lease || ! flock($workspace->lease, LOCK_EX | LOCK_NB)) {
                throw new \RuntimeException('Private report lease unavailable.');
            }
            @chmod($directory.'/.lease', 0600);

            return $workspace;
        } finally {
            flock($guard, LOCK_UN);
            fclose($guard);
        }
    }

    private static function root(string $kind): string
    {
        if (! isset(self::ROOTS[$kind])) {
            throw new \InvalidArgumentException('Invalid report workspace.');
        }
        $private = storage_path('app/private');
        $root = $private.'/'.self::ROOTS[$kind];
        // Never follow redirected storage directories, including Windows junctions.
        foreach ([storage_path(), storage_path('app'), $private, $root] as $path) {
            if (is_link($path) || (file_exists($path) && strcasecmp(str_replace('\\', '/', realpath($path)), str_replace('\\', '/', $path)) !== 0)) {
                throw new \RuntimeException('Unsafe report workspace.');
            }
        }
        if (! is_dir($root) && ! @mkdir($root, 0700, true) && ! is_dir($root)) {
            throw new \RuntimeException('Private report workspace unavailable.');
        }

        return $root;
    }

    private static function guard(string $root)
    {
        $path = $root.'/.cleanup.lock';
        if (is_link($path)) {
            throw new \RuntimeException('Unsafe report lock.');
        }
        $handle = @fopen($path, 'c+b');
        if (! $handle || ! flock($handle, LOCK_EX)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw new \RuntimeException('Private report lock unavailable.');
        }
        @chmod($path, 0600);

        return $handle;
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        if (is_resource($this->lease)) {
            flock($this->lease, LOCK_UN);
            fclose($this->lease);
        }
        // Reacquire under the root guard: a competing cleaner may already have removed it.
        $result = ['removed' => 0, 'preserved' => 0, 'failed' => 0];
        try {
            self::sweep($this->kind, $this->directory, $result);
        } catch (\Throwable) {
            self::failure($result);
        }
    }

    public static function cleanup(): array
    {
        $result = ['removed' => 0, 'preserved' => 0, 'failed' => 0];
        foreach (array_keys(self::ROOTS) as $kind) {
            try {
                self::sweep($kind, null, $result);
            } catch (\Throwable) {
                self::failure($result);
            }
        }

        return $result;
    }

    private static function sweep(string $kind, ?string $only, array &$result): void
    {
        $root = self::root($kind);
        $guard = self::guard($root);
        try {
            $entries = $only === null ? @scandir($root) : [basename($only)];
            if ($entries === false) {
                throw new \RuntimeException('Report cleanup unavailable.');
            }
            foreach ($entries as $entry) {
                if (! preg_match('/\Ageneration-[a-f0-9]{32}\z/', $entry)) {
                    continue;
                }
                $directory = $root.'/'.$entry;
                if (! is_dir($directory) || is_link($directory) || realpath($directory) !== realpath($root).DIRECTORY_SEPARATOR.$entry) {
                    continue;
                }
                $lock = $directory.'/.lease';
                if (! is_file($lock) || is_link($lock)) {
                    continue;
                }
                clearstatcache(true, $lock);
                $modified = @filemtime($lock);
                if ($modified === false) {
                    self::failure($result);

                    continue;
                }
                if ($only === null && $modified > time() - max(60, (int) config('reports.temporary_retention_seconds', 3600))) {
                    $result['preserved']++;

                    continue;
                }
                $lease = @fopen($lock, 'r+b');
                if (! $lease) {
                    self::failure($result);

                    continue;
                }
                if (! flock($lease, LOCK_EX | LOCK_NB)) {
                    fclose($lease);
                    $result['preserved']++;

                    continue;
                }
                $success = true;
                try {
                    self::removeContents($directory);
                } catch (\Throwable) {
                    $success = false;
                    self::failure($result);
                } finally {
                    flock($lease, LOCK_UN);
                    fclose($lease);
                }
                if ($success) {
                    // Root guard prevents creation/cleanup races while Windows requires a closed handle.
                    if (@unlink($lock) && @rmdir($directory)) {
                        $result['removed']++;
                    } else {
                        if (is_dir($directory) && ! file_exists($lock)) {
                            @touch($lock, $modified ?: time());
                        }
                        self::failure($result);
                    }
                }
            }
        } finally {
            flock($guard, LOCK_UN);
            fclose($guard);
        }
    }

    private static function removeContents(string $directory): void
    {
        $entries = @scandir($directory);
        if ($entries === false) {
            throw new \RuntimeException('Report cleanup failed.');
        }
        foreach ($entries as $entry) {
            if (in_array($entry, ['.', '..', '.lease'], true)) {
                continue;
            }
            $path = $directory.'/'.$entry;
            if (is_link($path) || realpath($path) !== realpath($directory).DIRECTORY_SEPARATOR.$entry) {
                throw new \RuntimeException('Unsafe report temporary entry.');
            }
            if (is_dir($path)) {
                self::removeContents($path);
                $removed = @rmdir($path);
            } else {
                $removed = @app(Filesystem::class)->delete($path);
            }
            if (! $removed) {
                throw new \RuntimeException('Report cleanup failed.');
            }
        }
    }

    private static function failure(array &$result): void
    {
        $result['failed']++;
        Log::warning('Report temporary cleanup failed.', ['reason' => 'private_workspace_unavailable']);
    }

    public function __destruct()
    {
        $this->close();
    }
}
