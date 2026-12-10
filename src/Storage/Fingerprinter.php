<?php

namespace Phpguard\Laracheck\Storage;

/**
 * Decides which exceptions are "the same problem" (grouped into one issue).
 *
 * Priority: explicit client fingerprint > in-app stack frames (class::function, no line numbers,
 * so edits and deploy paths don't split issues) > normalized message.
 */
class Fingerprinter
{
    public function for(array $event): string
    {
        $exception = $event['exception'] ?? [];
        $class = (string) ($exception['class'] ?? 'Exception');

        if (! empty($event['fingerprint'])) {
            $parts = array_map('strval', (array) $event['fingerprint']);

            return sha1('custom|'.implode('|', $parts));
        }

        $frames = array_values(array_filter(
            is_array($exception['frames'] ?? null) ? $exception['frames'] : [],
            fn ($f) => is_array($f) && ($f['in_app'] ?? false),
        ));

        if ($frames !== []) {
            $signature = array_map(fn (array $f) => isset($f['class'])
                ? $f['class'].'::'.($f['function'] ?? '')
                : basename((string) ($f['file'] ?? '')).':'.($f['function'] ?? ''),
                array_slice($frames, 0, 5));

            return sha1($class.'|frames|'.implode('|', $signature));
        }

        return sha1($class.'|message|'.self::normalizeMessage((string) ($exception['message'] ?? '')));
    }

    public static function normalizeMessage(string $message): string
    {
        $message = preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '<uuid>', $message);
        $message = preg_replace('/(["\']).*?\1/', '<str>', $message);
        $message = preg_replace('/\b0x[0-9a-f]+\b|\b[0-9a-f]{16,}\b/i', '<hex>', $message);

        return preg_replace('/\d+(\.\d+)?/', '<n>', $message);
    }
}
