<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Browser\BrowserIngest;
use Phpguard\Laracheck\Browser\IngestStats;
use Phpguard\Laracheck\Browser\Injector;
use Phpguard\Laracheck\Storage\DatabaseStorage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Public endpoints used by the browser SDK on your app's pages: the scripts and the ingest URL.
 * No session, no CSRF, no login: protected by a per-IP rate limit and a payload size limit.
 */
class BrowserController extends Controller
{
    private const FILES = ['browser.js', 'recorder.js'];

    public function script(Injector $injector, string $file): BinaryFileResponse
    {
        abort_unless(in_array($file, self::FILES, true) && $injector->enabled(), 404);

        return response()->file(AssetController::path($file), [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    public function ingest(Request $request, Injector $injector, BrowserIngest $ingest): Response
    {
        abort_unless($injector->enabled(), 404);

        // a high safety limit per IP: offices and proxies send many visitors through one address
        if ($this->tooMany('laracheck-ingest:ip:'.$request->ip(), (int) config('laracheck.browser.ip_rate_limit', 5000))) {
            return $this->reject('rate_limit', 429);
        }

        $max = max(1, (int) config('laracheck.browser.max_payload_kb', 5120)) * 1024;
        $body = (string) $request->getContent();
        if (strlen($body) > $max) {
            return $this->reject('too_large', 413);
        }

        if ($request->query('z')) {
            $body = @gzdecode($body, $max + 1);
            if ($body === false) {
                return $this->reject('bad_request', 400);
            }
        }
        if (strlen($body) > $max) {
            return $this->reject('too_large', 413);
        }

        $payload = json_decode($body, true);
        if (! is_array($payload)) {
            return $this->reject('bad_request', 400);
        }

        // the real limit is per browser session (every tab sends a payload every few seconds)
        $session = $payload['session']['id'] ?? null;
        if (is_string($session) && Str::isUuid($session)
            && $this->tooMany('laracheck-ingest:s:'.strtolower($session), (int) config('laracheck.browser.rate_limit', 120))) {
            return $this->reject('rate_limit', 429);
        }

        try {
            $result = $ingest->ingest($payload, $request->userAgent(), $request->ip());
        } catch (\InvalidArgumentException) {
            return $this->reject('invalid', 422);
        } catch (\Throwable $e) {
            DatabaseStorage::$lastError = $e; // e.g. tables not migrated yet: never a 500 in the user's console

            return $this->reject('error', 503);
        }

        // tells the browser SDK to stop recording this session (it reached its size limit)
        return response()->noContent()->withHeaders($result['replay_stopped'] ? ['X-Laracheck-Replay' => 'stop'] : []);
    }

    /**
     * Best effort: when the app's cache store fails (a database cache deadlocks when many tabs behind one IP
     * hit the same counter row at once), the payload goes through instead of the request failing.
     */
    private function tooMany(string $key, int $perMinute): bool
    {
        try {
            if (RateLimiter::tooManyAttempts($key, max(1, $perMinute))) {
                return true;
            }
            RateLimiter::hit($key, 60);
        } catch (\Throwable $e) {
            DatabaseStorage::$lastError = $e;
        }

        return false;
    }

    private function reject(string $reason, int $status): Response
    {
        IngestStats::rejected($reason);

        return response('', $status, $status === 429 ? ['Retry-After' => '60'] : []);
    }

    public static function url(string $file): string
    {
        return route('laracheck.sdk', $file).'?v='.substr(md5_file(AssetController::path($file)) ?: '', 0, 8);
    }
}
