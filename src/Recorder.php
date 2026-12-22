<?php

namespace Phpguard\Laracheck;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Security\Signatures;
use Phpguard\Laracheck\Storage\Storage;
use Phpguard\Laracheck\Support\ExceptionSerializer;
use Phpguard\Laracheck\Support\Paths;
use Phpguard\Laracheck\Support\RequestSerializer;
use Throwable;

/**
 * Buffers everything that happens in one unit of work (request, job, scheduled task) under one trace id
 * and stores it in one go when that unit of work ends (after the response was sent).
 *
 * Outside a unit of work (artisan commands, tinker, a queue worker between jobs) only exceptions are kept.
 */
class Recorder
{
    public const VERSION = '0.2.1';

    private string $traceId;

    /** Inside a request, queued job or scheduled task. */
    private bool $active = false;

    /** Writing to storage right now: our own queries, mails and HTTP calls must not be recorded. */
    private bool $storing = false;

    private bool $sampled = true;

    private array $events = [];

    private array $breadcrumbs = [];

    private ?array $user = null;

    private ?Request $request = null;

    /** Browser session (from the browser SDK's cookie or header) the current request belongs to. */
    private ?string $sessionId = null;

    private bool $requestSeen = false;

    private float $requestStart = 0.0;

    private int $queryCount = 0;

    private float $queryMs = 0.0;

    private int $cacheHits = 0;

    private int $cacheMisses = 0;

    private bool $capturing = false;

    /** Limits read once per unit of work: recordQuery() runs for every query and must stay cheap. */
    private int $maxBreadcrumbs = 30;

    private int $maxQueries = 500;

    /** Exceptions already captured; weak so finished exceptions can still be garbage-collected. */
    private \WeakMap $captured;

    public function __construct(
        private Application $app,
        private Storage $storage,
        private Paths $paths,
        private ExceptionSerializer $exceptions,
        private RequestSerializer $requests,
    ) {
        $this->captured = new \WeakMap;
        $this->startTrace(active: false);
    }

    public function config(string $key, mixed $default = null): mixed
    {
        return $this->app['config']->get("laracheck.{$key}", $default);
    }

    public function enabled(): bool
    {
        return (bool) $this->config('enabled', true);
    }

    public function setStorage(Storage $storage): void
    {
        $this->storage = $storage;
    }

    public function traceId(): string
    {
        return $this->traceId;
    }

    public function sessionId(): ?string
    {
        return $this->sessionId;
    }

    public function isSampled(): bool
    {
        return $this->sampled;
    }

    /** Begin a new unit of work. Buffered events keep the trace id they were recorded with. */
    public function startTrace(?bool $sampled = null, bool $active = true): void
    {
        $this->active = $active;
        $this->traceId = (string) Str::uuid();
        $rate = (float) $this->config('sample_rate', 1.0);
        $this->sampled = $sampled ?? ($rate >= 1.0 || ($rate > 0.0 && mt_rand() / mt_getrandmax() < $rate));
        $this->breadcrumbs = [];
        $this->maxBreadcrumbs = (int) $this->config('breadcrumbs', 30);
        $this->maxQueries = (int) $this->config('max_queries_per_trace', 500);
        $this->queryCount = 0;
        $this->queryMs = 0.0;
        $this->cacheHits = 0;
        $this->cacheMisses = 0;
        $this->user = null;
        $this->sessionId = null;
    }

    public function beginRequest(Request $request): void
    {
        // Fresh trace and counters per request (also drops whatever boot/middleware did before, and
        // gives each request its own trace on long-running servers such as Octane).
        $this->startTrace($this->requestSeen ? null : $this->sampled);

        $this->requestSeen = true;
        $this->request = $request;
        $this->active = true;
        $this->sessionId = self::browserSession($request);
        if ($this->shouldIgnoreRequest($request)) {
            $this->sampled = false; // dashboard, health checks...: keep exceptions only
        }
        $this->requestStart = defined('LARAVEL_START') && ! isset($_SERVER['LARAVEL_OCTANE'])
            ? LARAVEL_START
            : microtime(true);
    }

    public const SESSION_COOKIE = 'laracheck_sid';

    public const SESSION_HEADER = 'X-Laracheck-Session';

    /** Same-origin fetch/XHR send the header; page loads and form posts carry the cookie. */
    public static function browserSession(Request $request): ?string
    {
        $id = $request->headers->get(self::SESSION_HEADER) ?: $request->cookies->get(self::SESSION_COOKIE);

        return is_string($id) && Str::isUuid($id) ? strtolower($id) : null;
    }

    /** Stop recording performance data until the next unit of work starts (exceptions are still kept). */
    public function endTrace(): void
    {
        $this->active = false;
    }

    public function shouldIgnoreRequest(Request $request): bool
    {
        $path = ltrim($request->path(), '/');
        $dashboard = trim((string) $this->config('path', 'laracheck'), '/');
        $patterns = [...(array) $this->config('ignore_paths', []), $dashboard, $dashboard.'/*'];

        foreach ($patterns as $pattern) {
            if (fnmatch(ltrim($pattern, '/'), $path) || $path === ltrim($pattern, '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether record() would keep an event now. Callers check it before building an expensive event (a
     * backtrace per query, the user lookup), so requests left out by sample_rate cost next to nothing.
     */
    public function recording(bool $always = false): bool
    {
        return ! $this->storing && $this->enabled() && ($always || ($this->sampled && $this->active));
    }

    /** Low-level: add an event to the buffer under the current trace. */
    public function record(array $event, bool $always = false): void
    {
        if (! $this->recording($always)) {
            return;
        }

        $event += ['trace_id' => $this->traceId, 'timestamp' => microtime(true)];
        if ($this->sessionId !== null && in_array($event['type'], ['request', 'exception', 'log'], true)) {
            $event += ['session_id' => $this->sessionId];
        }
        $this->events[] = $event;

        if (count($this->events) >= (int) $this->config('max_buffered_events', 1000)) {
            $this->flush();
        }
    }

    public function captureException(Throwable $e, array $context = [], bool $handled = true): void
    {
        if ($this->capturing || $this->storing || ! $this->enabled() || isset($this->captured[$e])) {
            return;
        }

        foreach ((array) $this->config('ignore_exceptions', []) as $class) {
            if ($e instanceof $class) {
                return;
            }
        }

        $this->captured[$e] = true;
        $this->capturing = true; // anything failing below must not recurse into us

        try {
            $event = [
                'type' => 'exception',
                'level' => 'error',
                'handled' => $handled,
                'exception' => $this->exceptions->serialize($e),
                'breadcrumbs' => $this->breadcrumbs,
                'context' => $context,
                'runtime' => [
                    'php' => PHP_VERSION,
                    'laravel' => $this->app->version(),
                    'sapi' => PHP_SAPI,
                ],
            ];

            if ($this->request) {
                $event['request'] = $this->requests->serialize($this->request);
            }

            if ($user = $this->user ?? $this->resolveUser()) {
                $event['user'] = $user;
            }

            $this->record($event, always: true);
        } catch (Throwable) {
            // never let monitoring break the application
        } finally {
            $this->capturing = false;
        }
    }

    public function recordRequest(Request $request, int $status): void
    {
        if (! $this->recording()) {
            return;
        }

        $this->record([
            'type' => 'request',
            'method' => $request->getMethod(),
            'route' => $request->route()?->uri(),
            'url' => $this->requests->url($request),
            'status' => $status,
            'duration_ms' => round((microtime(true) - ($this->requestStart ?: microtime(true))) * 1000, 3),
            'memory_peak' => memory_get_peak_usage(true),
            'user_id' => ($this->user ?? $this->resolveUser())['id'] ?? null,
            'ip' => $request->ip(),
            'query_count' => $this->queryCount,
            'query_ms' => round($this->queryMs, 3),
            'cache_hits' => $this->cacheHits,
            'cache_misses' => $this->cacheMisses,
        ]);
    }

    /**
     * A request that looks like an attack (Security\Signatures) or ended in one of security.statuses.
     * Kept for every request, also those left out by sample_rate.
     */
    public function inspectRequest(Request $request, int $status): void
    {
        if (! $this->config('security.enabled', true)) {
            return;
        }

        try {
            $found = Signatures::inspect($request);
            $signature = $found['signature'] ?? null;
            if ($signature === null && ! in_array($status, array_map('intval', (array) $this->config('security.statuses', [401, 403, 404, 419, 429])), true)) {
                return;
            }

            $this->recordSecurity('request', [
                'signature' => $signature,
                'identifier' => $found['detail'] ?? null, // e.g. the name of a dangerous upload
                'status' => $status,
                'user_id' => ($this->user ?? $this->resolveUser())['id'] ?? null,
            ], $request);
        } catch (Throwable) {
            // never let monitoring break the application
        }
    }

    /** Security event (request, login_failed, lockout) with the IP address, URL and browser of the current request. */
    public function recordSecurity(string $kind, array $data = [], ?Request $request = null): void
    {
        if (! $this->config('security.enabled', true)) {
            return;
        }

        $request ??= $this->active ? $this->request : null;
        if ($request) {
            $ip = $request->ip();
            if ($ip !== null && in_array($ip, (array) $this->config('security.ignore_ips', []), true)) {
                return;
            }

            $data += [
                'ip' => $ip,
                'method' => $request->getMethod(),
                'url' => $this->requests->url($request),
                'route' => $request->route()?->uri(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            ];
        }

        $this->record(['type' => 'security', 'kind' => $kind] + $data, always: true);
    }

    public function recordQuery(string $sql, float $ms, ?string $connection): void
    {
        if ($this->storing) {
            return;
        }

        $this->queryCount++;
        $this->queryMs += $ms;
        $this->addBreadcrumb('query', mb_substr($sql, 0, 500), ['ms' => round($ms, 2)]);

        // cheap checks first: a request left out by sampling stops here without reading the config
        if ($this->queryCount > $this->maxQueries || ! $this->sampled || ! $this->active || ! $this->recording()) {
            return;
        }

        $this->record([
            'type' => 'query',
            'sql' => mb_substr($sql, 0, 10000),
            'connection' => $connection,
            'duration_ms' => round($ms, 3),
            'location' => $this->paths->callerLocation(),
            'timestamp' => microtime(true) - $ms / 1000,
        ]);
    }

    public const LOG_LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    public function recordLog(string $level, string $message, array $context = []): void
    {
        $rank = array_search(strtolower($level), self::LOG_LEVELS, true);
        $minimum = array_search((string) $this->config('logs.level', 'info'), self::LOG_LEVELS, true);
        if ($this->storing || $this->capturing || ! $this->config('logs.enabled', true) || $rank === false || $rank < (int) $minimum
            || ! $this->recording(always: $rank >= 3)) {
            return;
        }

        // exceptions as "Class: message", then the usual redaction (password, token...)
        array_walk_recursive($context, function (&$value) {
            if ($value instanceof Throwable) {
                $value = $value::class.': '.mb_substr($value->getMessage(), 0, 1000);
            }
        });
        $context = $this->requests->redact($context);
        $json = $context ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;

        $this->record([
            'type' => 'log',
            'level' => self::LOG_LEVELS[$rank],
            'message' => mb_substr($message, 0, 4000),
            'context' => $json !== null && strlen($json) > 8000 ? mb_substr($json, 0, 8000) : $json,
        ], always: $rank >= 3); // warnings and worse: also outside sampled requests and in commands
    }

    public function cacheHit(): void
    {
        $this->cacheHits++;
    }

    public function cacheMiss(): void
    {
        $this->cacheMisses++;
    }

    public function addBreadcrumb(string $type, string $message, array $data = []): void
    {
        $this->breadcrumbs[] = array_filter([
            'type' => $type,
            'message' => $message,
            'data' => $data ?: null,
            'timestamp' => microtime(true),
        ], fn ($v) => $v !== null);

        if (count($this->breadcrumbs) > $this->maxBreadcrumbs) {
            $this->breadcrumbs = array_slice($this->breadcrumbs, -$this->maxBreadcrumbs);
        }
    }

    public function setUser(?array $user): void
    {
        $this->user = $user === null ? null : array_map(fn ($v) => is_scalar($v) ? (string) $v : $v, $user);
    }

    /** Store buffered events. Called automatically at the end of a request, job and scheduled task. Never throws. */
    public function flush(): void
    {
        if ($this->events === [] || $this->storing) {
            return;
        }

        $events = $this->events;
        $this->events = [];
        $this->storing = true;

        try {
            $this->storage->store([
                'environment' => $this->config('environment'),
                'release' => $this->config('release'),
                'server' => $this->config('server'),
                'events' => $events,
            ]);
        } catch (Throwable) {
            // never let monitoring break the application
        } finally {
            $this->storing = false;
        }
    }

    public function hasPendingEvents(): bool
    {
        return $this->events !== [];
    }

    private function resolveUser(): ?array
    {
        try {
            if (! $this->app->bound('auth') || ! $this->app->resolved('auth')) {
                return null;
            }

            $user = $this->app['auth']->guard()->user();
            if (! $user) {
                return null;
            }

            $data = [];
            foreach ((array) $this->config('user_fields', ['id']) as $field) {
                $value = $field === 'id' && method_exists($user, 'getAuthIdentifier') ? $user->getAuthIdentifier() : ($user->{$field} ?? null);
                if ($value !== null && is_scalar($value)) {
                    $data[$field] = (string) $value;
                }
            }

            return $data ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
