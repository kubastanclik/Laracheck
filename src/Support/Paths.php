<?php

namespace Phpguard\Laracheck\Support;

/**
 * Decides what is "your code" (in-app) and shortens paths so they're identical across servers/deploys.
 */
class Paths
{
    /** @var string[] */
    private array $roots;

    private string $packageDir;

    public function __construct(array $inAppPaths)
    {
        $this->roots = array_values(array_filter(array_map(fn ($p) => rtrim((string) realpath($p) ?: $p, DIRECTORY_SEPARATOR), $inAppPaths)));
        $this->packageDir = dirname(__DIR__);
    }

    public function isInApp(?string $file): bool
    {
        if (! $file || str_contains($file, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR) || str_starts_with($file, $this->packageDir)) {
            return false;
        }

        foreach ($this->roots as $root) {
            if (str_starts_with($file, $root.DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    public function relative(?string $file): ?string
    {
        if ($file === null) {
            return null;
        }

        foreach ($this->roots as $root) {
            if (str_starts_with($file, $root.DIRECTORY_SEPARATOR)) {
                return substr($file, strlen($root) + 1);
            }
        }

        return $file;
    }

    /** "path/File.php:line" of the first in-app frame of the current call stack. */
    public function callerLocation(): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $frame) {
            if (isset($frame['file']) && $this->isInApp($frame['file'])) {
                return $this->relative($frame['file']).':'.($frame['line'] ?? 0);
            }
        }

        return null;
    }
}
