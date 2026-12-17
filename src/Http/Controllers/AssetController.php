<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AssetController extends Controller
{
    private const FILES = [
        'laracheck.css' => 'text/css; charset=UTF-8',
        'laracheck.js' => 'application/javascript; charset=UTF-8',
        'replay.js' => 'application/javascript; charset=UTF-8',
        'favicon.svg' => 'image/svg+xml',
        'geist-latin.woff2' => 'font/woff2',
        'geist-latin-ext.woff2' => 'font/woff2',
        'geist-mono-latin.woff2' => 'font/woff2',
        'geist-mono-latin-ext.woff2' => 'font/woff2',
    ];

    public function __invoke(string $file): BinaryFileResponse
    {
        abort_unless(isset(self::FILES[$file]), 404);

        return response()->file(self::path($file), [
            'Content-Type' => self::FILES[$file],
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    public static function path(string $file): string
    {
        return dirname(__DIR__, 3).'/resources/dist/'.$file;
    }

    /** URL with a content hash so browsers pick up a new version after composer update. */
    public static function url(string $file): string
    {
        return route('laracheck.asset', $file).'?v='.substr(md5_file(self::path($file)), 0, 8);
    }
}
