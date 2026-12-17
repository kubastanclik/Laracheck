<?php

namespace Phpguard\Laracheck\Support;

/**
 * "Open in editor" links for stack frames and query locations. The editor and the project's path on the
 * developer's own computer come from Settings (per browser), so a production dashboard opens local files.
 */
class Editor
{
    /** URL templates: {path} is the absolute file path, {line} the line number. */
    public const EDITORS = [
        'phpstorm' => ['PhpStorm', 'phpstorm://open?file={path:query}&line={line}'],
        'idea' => ['IntelliJ IDEA', 'idea://open?file={path:query}&line={line}'],
        'vscode' => ['VS Code', 'vscode://file/{path}:{line}'],
        'cursor' => ['Cursor', 'cursor://file/{path}:{line}'],
        'windsurf' => ['Windsurf', 'windsurf://file/{path}:{line}'],
        'zed' => ['Zed', 'zed://file/{path}:{line}'],
        'sublime' => ['Sublime Text', 'subl://open?url=file://{path:query}&line={line}'],
        'nova' => ['Nova', 'nova://open?path={path:query}&line={line}'],
    ];

    /** Link for a file as stored by laracheck (relative to the app, or absolute) and a line. */
    public static function url(?string $file, int|string|null $line): ?string
    {
        $preferences = Preferences::current();
        if (! $file || ! $preferences->editor || str_starts_with($file, '[') || preg_match('#^[a-z]+://#i', $file)) {
            return null;
        }

        $root = rtrim($preferences->projectPath ?: base_path(), '/\\');
        $base = rtrim(base_path(), '/\\');
        $relative = str_starts_with($file, $base.'/') ? substr($file, strlen($base) + 1) : $file;
        $path = str_starts_with($relative, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $relative) ? $relative : $root.'/'.$relative;

        return self::link($preferences->editor, $path, (int) $line ?: 1);
    }

    public static function link(string $editor, string $path, int $line): ?string
    {
        $template = self::EDITORS[$editor][1] ?? null;
        if ($template === null) {
            return null;
        }

        $path = str_replace('\\', '/', $path);

        return strtr($template, [
            '{path:query}' => rawurlencode($path),
            '{path}' => implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/')))),
            '{line}' => (string) $line,
        ]);
    }

    /** "app/Http/Controllers/UserController.php:21" → link */
    public static function location(?string $location): ?string
    {
        if (! $location || ! preg_match('/^(.+):(\d+)$/', $location, $m)) {
            return null;
        }

        return self::url($m[1], (int) $m[2]);
    }
}
