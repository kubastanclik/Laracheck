<?php

namespace Phpguard\Laracheck\Browser;

use Throwable;

/**
 * Turns minified browser stack frames (https://app.test/build/assets/app-4f1a.js:1:2345) into the original
 * file, line, function and code, using the bundler's source maps (Vite: build.sourcemap = 'hidden').
 *
 * Maps are read from public/ (or LARACHECK_SOURCEMAPS_PATH, a folder with the same layout, for maps you
 * keep off the web server). A map is found next to the bundle (app.js.map) or via its sourceMappingURL.
 */
class SourceMaps
{
    private const MAX_MAP_BYTES = 25 * 1024 * 1024;

    private const CONTEXT_LINES = 5;

    private const BASE64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

    /** @var array<string, array|null> parsed maps of this request, by path */
    private array $maps = [];

    public function enabled(): bool
    {
        return (bool) config('laracheck.browser.sourcemaps', true);
    }

    /**
     * @param  list<array>  $frames  frames as sent by the browser SDK
     * @param  string|null  $host  only frames of this host are looked up (the app's own scripts)
     */
    public function resolve(array $frames, ?string $host = null): array
    {
        if (! $this->enabled()) {
            return $frames;
        }

        foreach ($frames as $i => $frame) {
            try {
                $resolved = $this->frame($frame, $host);
                if ($resolved !== null) {
                    $frames[$i] = $resolved;
                }
            } catch (Throwable) {
                // a broken map leaves the frame as it was
            }
        }

        return $frames;
    }

    private function frame(array $frame, ?string $host): ?array
    {
        $url = $frame['file'] ?? null;
        $line = (int) ($frame['line'] ?? 0);
        $column = (int) ($frame['column'] ?? 0);
        if (! is_string($url) || $line < 1 || ! preg_match('#^https?://#i', $url)) {
            return null;
        }
        if ($host !== null && parse_url($url, PHP_URL_HOST) !== $host) {
            return null;
        }

        $script = $this->localFile((string) parse_url($url, PHP_URL_PATH));
        $map = $script ? $this->map($script) : null;
        if ($map === null) {
            return null;
        }

        $segment = $this->lookup($map, $line - 1, max(0, $column - 1));
        if ($segment === null) {
            return null;
        }

        [$sourceIndex, $originalLine, $originalColumn] = $segment;
        $source = $map['sources'][$sourceIndex] ?? null;
        if ($source === null) {
            return null;
        }

        $file = $this->sourcePath($source, $map);
        $resolved = [
            'file' => $file,
            'line' => $originalLine + 1,
            'column' => $originalColumn + 1,
            'function' => $frame['function'] ?? null,
            'in_app' => ! str_contains($file, 'node_modules/'),
            'lang' => 'js',
            'minified' => "{$url}:{$line}:{$column}",
        ];

        $content = $map['sourcesContent'][$sourceIndex] ?? null;
        if (is_string($content)) {
            $lines = preg_split('/\r\n|\r|\n/', $content);
            $context = [];
            for ($n = max(1, $originalLine + 1 - self::CONTEXT_LINES); $n <= min(count($lines), $originalLine + 1 + self::CONTEXT_LINES); $n++) {
                $context[$n] = mb_substr($lines[$n - 1], 0, 300);
            }
            $resolved['context'] = $context;
            // the mapping's name is the identifier at the error, not the function: find the enclosing one
            $resolved['function'] = $this->enclosingFunction($lines, $originalLine) ?? $resolved['function'];
        }

        return array_filter($resolved, fn ($v) => $v !== null);
    }

    /** Nearest function declaration above the line (function x, x = () =>, x(...) {), at most 80 lines up. */
    private function enclosingFunction(array $lines, int $line): ?string
    {
        $patterns = [
            '/\bfunction\s*\*?\s*([A-Za-z_$][\w$]*)\s*\(/',
            '/([A-Za-z_$][\w$]*)\s*[:=]\s*(?:async\s*)?(?:function\b|\([^)]*\)\s*=>|[A-Za-z_$][\w$]*\s*=>)/',
            '/^\s*(?:(?:public|private|protected|static|async|get|set)\s+)*([A-Za-z_$][\w$]*)\s*\([^)]*\)\s*\{/',
        ];
        for ($n = $line; $n >= max(0, $line - 80); $n--) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $lines[$n] ?? '', $m) && ! in_array($m[1], ['if', 'for', 'while', 'switch', 'catch', 'function', 'return'], true)) {
                    return $m[1];
                }
            }
        }

        return null;
    }

    /** The bundle's file on disk, only inside the maps folder (no ../ escapes). */
    private function localFile(string $path): ?string
    {
        $root = realpath((string) (config('laracheck.browser.sourcemaps_path') ?: public_path()));
        if ($root === false || $path === '' || str_contains($path, "\0")) {
            return null;
        }

        $candidate = $root.'/'.ltrim(rawurldecode($path), '/');
        $real = realpath($candidate) ?: realpath($candidate.'.map');
        if ($real === false || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return str_ends_with($real, '.map') ? substr($real, 0, -4) : $real;
    }

    private function map(string $script): ?array
    {
        if (array_key_exists($script, $this->maps)) {
            return $this->maps[$script];
        }

        $json = null;
        if (is_file($script.'.map')) {
            $json = filesize($script.'.map') <= self::MAX_MAP_BYTES ? file_get_contents($script.'.map') : null;
        } elseif (is_file($script) && filesize($script) <= self::MAX_MAP_BYTES) {
            // //# sourceMappingURL=app.js.map, or an inline data: URL
            $tail = substr((string) file_get_contents($script), -100_000);
            if (preg_match('~//[#@]\s*sourceMappingURL=(\S+)\s*$~', $tail, $m)) {
                if (preg_match('~^data:application/json[^,]*;base64,(.+)$~', $m[1], $inline)) {
                    $json = base64_decode($inline[1]);
                } elseif (! preg_match('~^[a-z]+:~i', $m[1])) {
                    $file = realpath(dirname($script).'/'.$m[1]);
                    $root = realpath((string) (config('laracheck.browser.sourcemaps_path') ?: public_path()));
                    if ($file && $root && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && filesize($file) <= self::MAX_MAP_BYTES) {
                        $json = file_get_contents($file);
                    }
                }
            }
        }

        $map = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($map) || ($map['version'] ?? null) !== 3 || ! is_string($map['mappings'] ?? null)) {
            return $this->maps[$script] = null;
        }
        $map['dir'] = dirname($script);

        return $this->maps[$script] = $map;
    }

    /**
     * The mapping segment covering a generated position: [source, original line, original column, name].
     * Source/line/column/name are deltas over the whole string, so earlier lines are decoded too.
     */
    private function lookup(array $map, int $line, int $column): ?array
    {
        $source = $originalLine = $originalColumn = $name = 0;
        $best = null;

        foreach (explode(';', $map['mappings']) as $index => $lineMappings) {
            if ($index > $line) {
                break;
            }
            $generatedColumn = 0;
            foreach ($lineMappings === '' ? [] : explode(',', $lineMappings) as $segment) {
                $values = $this->decodeVlq($segment);
                if ($values === []) {
                    continue;
                }
                $generatedColumn += $values[0];
                if (count($values) >= 4) {
                    $source += $values[1];
                    $originalLine += $values[2];
                    $originalColumn += $values[3];
                    $segmentName = null;
                    if (count($values) >= 5) {
                        $name += $values[4];
                        $segmentName = $name;
                    }
                    if ($index === $line && $generatedColumn <= $column) {
                        $best = [$source, $originalLine, $originalColumn, $segmentName];
                    }
                }
            }
        }

        return $best;
    }

    /** @return list<int> */
    private function decodeVlq(string $segment): array
    {
        $values = [];
        $value = $shift = 0;
        foreach (str_split($segment) as $char) {
            $digit = strpos(self::BASE64, $char);
            if ($digit === false) {
                return [];
            }
            $value += ($digit & 31) << $shift;
            if ($digit & 32) {
                $shift += 5;
            } else {
                $values[] = ($value & 1) ? -($value >> 1) : ($value >> 1);
                $value = $shift = 0;
            }
        }

        return $values;
    }

    /** "../../../resources/js/cart.js" next to the map → "resources/js/cart.js" (relative to the app when it is inside it). */
    private function sourcePath(string $source, array $map): string
    {
        $source = preg_replace('#^(webpack|vite)://[^/]*/#', '', ($map['sourceRoot'] ?? '').$source);
        $absolute = $this->normalize(str_starts_with($source, '/') ? $source : $map['dir'].'/'.$source);
        $base = rtrim(base_path(), '/').'/';

        if (str_starts_with($absolute, $base)) {
            return substr($absolute, strlen($base));
        }

        // outside this app (e.g. built in CI): keep the part from node_modules/ or resources/ on
        if (($at = strpos($absolute, '/node_modules/')) !== false) {
            return substr($absolute, $at + 1);
        }
        if (($at = strrpos($absolute, '/resources/')) !== false) {
            return substr($absolute, $at + 1);
        }

        return ltrim(preg_replace('#^(\.\./)+#', '', $source), '/');
    }

    private function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '.' && $part !== '') {
                $parts[] = $part;
            }
        }

        return '/'.implode('/', $parts);
    }
}
