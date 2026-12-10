<?php

namespace Phpguard\Laracheck\Support;

use Throwable;

class ExceptionSerializer
{
    private const MAX_FRAMES = 60;

    private const MAX_FRAMES_WITH_CONTEXT = 15;

    private const CONTEXT_LINES = 5;

    private const MAX_PREVIOUS = 3;

    /** @var array<string, string[]> */
    private array $fileCache = [];

    public function __construct(private Paths $paths) {}

    public function serialize(Throwable $e): array
    {
        $data = $this->one($e);

        $previous = [];
        for ($p = $e->getPrevious(); $p && count($previous) < self::MAX_PREVIOUS; $p = $p->getPrevious()) {
            $previous[] = $this->one($p);
        }
        if ($previous) {
            $data['previous'] = $previous;
        }

        return $data;
    }

    private function one(Throwable $e): array
    {
        return [
            'class' => $e::class,
            'message' => mb_substr($e->getMessage(), 0, 4000),
            'code' => is_int($e->getCode()) ? $e->getCode() : (string) $e->getCode(),
            'file' => $this->paths->relative($e->getFile()),
            'line' => $e->getLine(),
            'frames' => $this->frames($e),
        ];
    }

    /**
     * PHP traces list call sites; we convert them to "this function, at this line" frames, innermost first.
     */
    private function frames(Throwable $e): array
    {
        $trace = $e->getTrace();
        $frames = [];
        $file = $e->getFile();
        $line = $e->getLine();
        $withContext = 0;

        foreach (array_slice($trace, 0, self::MAX_FRAMES) as $call) {
            $frames[] = $this->frame($file, $line, $call['function'] ?? null, $call['class'] ?? null, $withContext);
            $file = $call['file'] ?? null;
            $line = $call['line'] ?? null;
        }
        if ($file !== null && count($frames) < self::MAX_FRAMES) {
            $frames[] = $this->frame($file, $line, null, null, $withContext);
        }

        return $frames;
    }

    private function frame(?string $file, ?int $line, ?string $function, ?string $class, int &$withContext): array
    {
        $inApp = $this->paths->isInApp($file);
        $frame = array_filter([
            'file' => $this->paths->relative($file),
            'line' => $line,
            'function' => $function,
            'class' => $class,
        ], fn ($v) => $v !== null);
        $frame['in_app'] = $inApp;

        if ($inApp && $file && $line && $withContext < self::MAX_FRAMES_WITH_CONTEXT) {
            $context = $this->context($file, $line);
            if ($context) {
                $frame['context'] = $context;
                $withContext++;
            }
        }

        return $frame;
    }

    /** @return array<int, string> line number => code */
    private function context(string $file, int $line): array
    {
        if (! isset($this->fileCache[$file])) {
            $this->fileCache[$file] = is_readable($file) && filesize($file) < 2_000_000 ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [];
        }

        $lines = $this->fileCache[$file];
        $out = [];
        for ($i = max(1, $line - self::CONTEXT_LINES); $i <= min(count($lines), $line + self::CONTEXT_LINES); $i++) {
            $out[$i] = mb_substr($lines[$i - 1], 0, 300);
        }

        return $out;
    }
}
