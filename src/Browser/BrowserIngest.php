<?php

namespace Phpguard\Laracheck\Browser;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Storage\DatabaseStorage;
use Phpguard\Laracheck\Storage\IssueRecorder;
use Phpguard\Laracheck\Support\Db;
use Throwable;

/**
 * Stores what the browser SDK sends: page views, JavaScript errors (as issues of the "javascript"
 * platform) and replay chunks, all under one browser session id.
 *
 * Browser clocks are often wrong: times are shifted by (server now - browser "sent_at"), and that
 * offset is kept on the session so server-side times can be placed on the replay's own timeline.
 */
class BrowserIngest
{
    private const MAX_EVENTS = 200;

    private const MAX_FRAMES = 50;

    private const MAX_BREADCRUMBS = 50;

    private const MAX_REPLAY_EVENTS = 20_000;

    public function __construct(private IssueRecorder $issues, private SourceMaps $sourceMaps) {}

    /** Set during ingest when the session's recording reached browser.replay.max_session_mb. */
    private bool $replayFull = false;

    private int $replayBytes = 0;

    /**
     * @return array{replay_stopped: bool} the SDK stops recording when told the session is full
     *
     * @throws \InvalidArgumentException for payloads that are not ours
     */
    public function ingest(array $payload, ?string $userAgent, ?string $ip): array
    {
        $session = is_array($payload['session'] ?? null) ? $payload['session'] : [];
        $id = $session['id'] ?? null;
        if (! is_string($id) || ! Str::isUuid($id)) {
            throw new \InvalidArgumentException('session.id must be a UUID');
        }
        $id = strtolower($id);

        $nowMs = (int) floor(microtime(true) * 1000);
        $skew = $this->clockSkew($id, $payload['sent_at'] ?? null, $nowMs);
        $events = array_slice(array_values(array_filter((array) ($payload['events'] ?? []), 'is_array')), 0, self::MAX_EVENTS);

        $this->touchSession($id, $session, $userAgent, $ip, $skew);
        $this->replayBytes = (int) Db::table('browser_sessions')->where('id', $id)->value('replay_bytes');
        $this->replayFull = false;

        $counts = ['page_views' => 0, 'errors_count' => 0, 'replay_bytes' => 0];
        $hasReplay = false;

        foreach ($events as $event) {
            try {
                switch ($event['type'] ?? null) {
                    case 'pageview':
                        $counts['page_views'] += $this->pageView($id, $event, $skew, $nowMs);
                        break;
                    case 'error':
                        $counts['errors_count'] += $this->error($id, $event, $session, $userAgent, $skew, $nowMs);
                        break;
                    case 'vitals':
                        $this->vitals($id, $event, $userAgent, $skew, $nowMs);
                        break;
                    case 'websocket':
                        $this->websocket($id, $event, $skew, $nowMs);
                        break;
                    case 'replay':
                        $bytes = $this->replay($id, $event);
                        $counts['replay_bytes'] += $bytes;
                        $hasReplay = $hasReplay || $bytes > 0;
                        break;
                }
            } catch (Throwable $e) {
                DatabaseStorage::$lastError = $e; // one bad event must not cost the others
            }
        }

        $extra = ['last_seen_at' => self::time($nowMs), 'clock_skew_ms' => $skew];
        if ($hasReplay) {
            $extra['has_replay'] = true;
        }
        Db::table('browser_sessions')->where('id', $id)->incrementEach($counts, $extra);

        return ['replay_stopped' => $this->replayFull];
    }

    /**
     * Server clock minus browser clock. Each payload measures it again (plus network time), so it only
     * changes when it moved by more than 2 s: otherwise jitter would shuffle the session's timeline.
     */
    private function clockSkew(string $session, mixed $sentAt, int $nowMs): int
    {
        $known = Db::table('browser_sessions')->where('id', $session)->value('clock_skew_ms');
        if (! is_numeric($sentAt)) {
            return (int) ($known ?? 0);
        }

        $measured = $nowMs - (int) $sentAt;

        return $known !== null && abs($measured - (int) $known) < 2000 ? (int) $known : $measured;
    }

    private function touchSession(string $id, array $session, ?string $userAgent, ?string $ip, int $skew): void
    {
        $now = self::time((int) floor(microtime(true) * 1000));

        Db::table('browser_sessions')->insertOrIgnore([
            'id' => $id,
            'entry_url' => DatabaseStorage::str(self::url($session['url'] ?? null) ?? '', 2048) ?? '',
            'user_agent' => DatabaseStorage::str($userAgent, 255),
            'screen' => DatabaseStorage::str($session['screen'] ?? null, 32),
            'ip' => DatabaseStorage::str($ip, 45),
            'environment' => DatabaseStorage::str(config('laracheck.environment'), 64),
            'clock_skew_ms' => $skew,
            'replay_policy' => ReplayPolicy::keepsOnlyErrors() ? 'errors' : null,
            'started_at' => $now,
            'last_seen_at' => $now,
        ]);
    }

    private function pageView(string $session, array $event, int $skew, int $nowMs): int
    {
        $url = self::url($event['url'] ?? null);
        if ($url === null) {
            return 0;
        }

        Db::table('browser_page_views')->insert([
            'session_id' => $session,
            'trace_id' => self::uuid($event['trace_id'] ?? null),
            'url' => DatabaseStorage::str($url, 2048),
            'title' => DatabaseStorage::str($event['title'] ?? null, 255),
            'occurred_at' => self::time(self::serverMs($event, $skew, $nowMs)),
        ]);

        return 1;
    }

    private function error(string $session, array $event, array $sessionData, ?string $userAgent, int $skew, int $nowMs): int
    {
        $message = DatabaseStorage::str($event['message'] ?? '', 4000) ?? '';
        $pageUrl = (string) ($sessionData['url'] ?? $event['url'] ?? '');
        $frames = $this->sourceMaps->resolve($this->frames($event['frames'] ?? [], $pageUrl), parse_url($pageUrl, PHP_URL_HOST) ?: null);

        if ($this->isNoise($message, $frames)) {
            return 0;
        }

        $top = collect($frames)->firstWhere('in_app', true) ?? ($frames[0] ?? []);
        $user = Db::table('browser_sessions')->where('id', $session)->value('user_id');
        $url = self::url($event['url'] ?? null) ?? self::url($sessionData['url'] ?? null);

        $this->issues->record([
            'type' => 'exception',
            'platform' => 'javascript',
            'session_id' => $session,
            'trace_id' => self::uuid($event['trace_id'] ?? null),
            'timestamp' => self::serverMs($event, $skew, $nowMs) / 1000,
            'level' => 'error',
            'handled' => (bool) ($event['handled'] ?? false),
            'exception' => [
                'class' => DatabaseStorage::str(preg_replace('/[^\w$.:\\\\-]/', '', (string) ($event['name'] ?? '')) ?: 'Error', 255),
                'message' => $message,
                'file' => isset($top['file']) ? self::path($top['file']) : null,
                'line' => $top['line'] ?? null,
                'frames' => $frames,
                'stack' => DatabaseStorage::str($event['stack'] ?? null, 20_000),
            ],
            'request' => array_filter(['method' => 'GET', 'url' => $url, 'headers' => array_filter(['user-agent' => $userAgent])]),
            'user' => $user ? ['id' => (string) $user] : null,
            'breadcrumbs' => $this->breadcrumbs($event['breadcrumbs'] ?? [], $skew),
            'context' => array_filter([
                'browser' => array_filter([
                    'url' => $url,
                    'user_agent' => $userAgent,
                    'screen' => DatabaseStorage::str($sessionData['screen'] ?? null, 32),
                    'mechanism' => DatabaseStorage::str($event['mechanism'] ?? null, 32),
                    'release' => DatabaseStorage::str($event['release'] ?? null, 128),
                ]),
                'extra' => self::scalars($event['context'] ?? []),
            ]),
            'tags' => self::scalars($event['tags'] ?? []),
        ], [
            'environment' => DatabaseStorage::str(config('laracheck.environment'), 64),
            'release' => DatabaseStorage::str($event['release'] ?? config('laracheck.release'), 128),
            'server' => null,
        ]);

        return 1;
    }

    /** Valid range per metric: browsers do send garbage now and then. */
    public const VITALS = ['lcp' => 120_000, 'inp' => 60_000, 'cls' => 10, 'fcp' => 120_000, 'ttfb' => 120_000];

    private function vitals(string $session, array $event, ?string $userAgent, int $skew, int $nowMs): void
    {
        $url = self::url($event['url'] ?? null);
        $values = [];
        foreach (self::VITALS as $metric => $max) {
            $value = $event[$metric] ?? null;
            $values[$metric] = is_numeric($value) && $value >= 0 && $value <= $max ? round((float) $value, $metric === 'cls' ? 4 : 1) : null;
        }
        if ($url === null || array_filter($values, fn ($v) => $v !== null) === []) {
            return;
        }

        Db::table('web_vitals')->insert($values + [
            'session_id' => $session,
            'trace_id' => self::uuid($event['trace_id'] ?? null),
            'path' => mb_substr(self::pathPattern($url), 0, 500),
            'url' => DatabaseStorage::str($url, 2048),
            'device' => preg_match('/Mobi|iPhone|Android.+Mobile|Windows Phone/i', (string) $userAgent) ? 'mobile' : 'desktop',
            'occurred_at' => self::time(self::serverMs($event, $skew, $nowMs)),
        ]);
    }

    /**
     * One WebSocket connection of the page. The SDK sends its running totals again while it is open and
     * once more when it closes: the row is created by the first report and updated by the next ones.
     */
    private function websocket(string $session, array $event, int $skew, int $nowMs): void
    {
        if (! config('laracheck.websockets.enabled', true)) {
            return;
        }

        $client = self::uuid($event['id'] ?? null);
        $url = is_string($event['url'] ?? null) && preg_match('#^wss?://#i', $event['url']) ? strtok($event['url'], '?#') : null;
        if ($client === null || $url === null) {
            return;
        }

        $ms = fn (string $key) => is_numeric($event[$key] ?? null) && $event[$key] > 0 ? min((int) $event[$key] + $skew, $nowMs) : null;
        $count = fn (string $key, int $max) => max(0, min($max, (int) ($event[$key] ?? 0)));
        $opened = $ms('opened_at');
        $closed = $ms('closed_at');
        $code = is_numeric($event['code'] ?? null) && $event['code'] >= 1000 && $event['code'] <= 4999 ? (int) $event['code'] : null;

        $values = [
            'opened_at' => $opened ? self::time($opened) : null,
            'closed_at' => $closed ? self::time($closed) : null,
            'duration_ms' => $opened && $closed ? max(0, $closed - $opened) : null,
            'close_code' => $code,
            'clean' => isset($event['clean']) ? (bool) $event['clean'] : null,
            'failed' => (bool) ($event['failed'] ?? false),
            'messages_in' => $count('messages_in', 4_000_000_000),
            'messages_out' => $count('messages_out', 4_000_000_000),
            'bytes_in' => $count('bytes_in', PHP_INT_MAX),
            'bytes_out' => $count('bytes_out', PHP_INT_MAX),
        ];

        $existing = Db::table('websocket_connections')->where('session_id', $session)->where('client_id', $client)->first();
        if ($existing) {
            // totals only grow, and a report that arrives late must not reopen a closed connection
            $update = array_filter($values, fn ($v) => $v !== null);
            foreach (['messages_in', 'messages_out', 'bytes_in', 'bytes_out'] as $key) {
                $update[$key] = max((int) $existing->{$key}, $values[$key]);
            }
            $update['failed'] = $values['failed'] || (bool) $existing->failed;
            Db::table('websocket_connections')->where('id', $existing->id)->update($update);

            return;
        }

        Db::table('websocket_connections')->insertOrIgnore($values + [
            'session_id' => $session,
            'client_id' => $client,
            'host' => DatabaseStorage::str(parse_url($url, PHP_URL_HOST).(parse_url($url, PHP_URL_PORT) ? ':'.parse_url($url, PHP_URL_PORT) : ''), 255),
            'url' => DatabaseStorage::str($url, 1024),
            'occurred_at' => self::time(self::serverMs($event, $skew, $nowMs)),
        ]);
    }

    /** https://shop.test/products/1842?ref=x → /products/{id} (ids, uuids and hashes collapse). */
    public static function pathPattern(string $url): string
    {
        $segments = array_map(fn ($s) => preg_match('/^(\d+|[0-9a-f]{8}-[0-9a-f-]{27}|[0-9a-f]{16,}|[A-Za-z0-9_-]{22,})$/i', $s) ? '{id}' : $s,
            explode('/', (string) parse_url($url, PHP_URL_PATH)));

        return '/'.ltrim(implode('/', $segments), '/');
    }

    private function replay(string $session, array $event): int
    {
        $events = array_values(array_filter((array) ($event['events'] ?? []),
            fn ($e) => is_array($e) && isset($e['type'], $e['timestamp']) && is_int($e['type']) && is_numeric($e['timestamp'])));
        if ($events === [] || count($events) > self::MAX_REPLAY_EVENTS) {
            return 0;
        }

        // one session's recording is capped: a tab left open overnight must not fill the database
        $limit = (int) round(max(0.0, (float) config('laracheck.browser.replay.max_session_mb', 25)) * 1024 * 1024);
        if ($this->replayBytes >= $limit) {
            $this->replayFull = true;

            return 0;
        }

        $json = json_encode($events, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $timestamps = array_column($events, 'timestamp');

        ReplayStore::store([
            'session_id' => $session,
            'seq' => max(0, (int) ($event['seq'] ?? 0)),
            'started_at' => (int) min($timestamps),
            'ended_at' => (int) max($timestamps),
            'events_count' => count($events),
            'bytes' => strlen($json),
            'occurred_at' => self::time((int) floor(microtime(true) * 1000)),
        ], $json);

        $this->replayBytes += strlen($json);
        $this->replayFull = $this->replayBytes >= $limit;

        return strlen($json);
    }

    /** @return list<array{file?: string, line?: int, column?: int, function?: string, in_app: bool}> */
    private function frames(mixed $frames, string $pageUrl): array
    {
        $host = parse_url($pageUrl, PHP_URL_HOST);
        $out = [];
        foreach (array_slice(is_array($frames) ? $frames : [], 0, self::MAX_FRAMES) as $frame) {
            if (! is_array($frame)) {
                continue;
            }
            $file = DatabaseStorage::str($frame['file'] ?? null, 1024);
            $out[] = array_filter([
                'file' => $file,
                'line' => isset($frame['line']) ? (int) $frame['line'] : null,
                'column' => isset($frame['column']) ? (int) $frame['column'] : null,
                'function' => DatabaseStorage::str($frame['function'] ?? null, 255),
            ], fn ($v) => $v !== null && $v !== '') + ['in_app' => $file !== null
                && (! $host || parse_url($file, PHP_URL_HOST) === $host)
                && ! str_contains($file, '/node_modules/')
                && ! self::isExtension($file)];
        }

        return $out;
    }

    private function breadcrumbs(mixed $crumbs, int $skew): array
    {
        $out = [];
        foreach (array_slice(is_array($crumbs) ? $crumbs : [], -self::MAX_BREADCRUMBS) as $crumb) {
            if (! is_array($crumb) || ! is_string($crumb['type'] ?? null)) {
                continue;
            }
            $data = self::scalars($crumb['data'] ?? []);
            if (isset($data['trace_id']) && ! self::uuid($data['trace_id'])) {
                unset($data['trace_id']);
            }
            $out[] = array_filter([
                'type' => DatabaseStorage::str($crumb['type'], 32),
                'message' => DatabaseStorage::str($crumb['message'] ?? '', 500),
                'data' => $data ?: null,
                'timestamp' => is_numeric($crumb['timestamp'] ?? null) ? ((int) $crumb['timestamp'] + $skew) / 1000 : null,
            ], fn ($v) => $v !== null);
        }

        return $out;
    }

    private function isNoise(string $message, array $frames): bool
    {
        foreach ((array) config('laracheck.browser.ignore_errors', []) as $pattern) {
            if ($pattern !== '' && str_contains($message, (string) $pattern)) {
                return true;
            }
        }

        // Thrown inside a browser extension, not in the app.
        return isset($frames[0]['file']) && self::isExtension($frames[0]['file']);
    }

    private static function isExtension(string $file): bool
    {
        return (bool) preg_match('#^(chrome|moz|safari|safari-web|ms-browser)-extension://#i', $file);
    }

    private static function serverMs(array $event, int $skew, int $nowMs): int
    {
        $ts = is_numeric($event['timestamp'] ?? null) ? (int) $event['timestamp'] + $skew : $nowMs;

        return min($ts, $nowMs);
    }

    /** Browser epoch milliseconds (already on the server clock) as a wall-clock time in the app timezone. */
    public static function time(int $ms): string
    {
        return CarbonImmutable::createFromTimestampMs($ms, CarbonImmutable::now()->getTimezone())->format('Y-m-d H:i:s.v');
    }

    private static function url(mixed $url): ?string
    {
        return is_string($url) && preg_match('#^https?://#i', $url) ? $url : null;
    }

    /** https://shop.test/build/app-1a2b.js?v=3 → /build/app-1a2b.js */
    private static function path(string $url): string
    {
        return parse_url($url, PHP_URL_PATH) ?: $url;
    }

    private static function uuid(mixed $id): ?string
    {
        return is_string($id) && Str::isUuid($id) ? strtolower($id) : null;
    }

    /** Flat key => scalar maps only (custom context from the browser). */
    private static function scalars(mixed $data): array
    {
        $out = [];
        foreach (array_slice(is_array($data) ? $data : [], 0, 50, true) as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $out[mb_substr((string) $key, 0, 64)] = is_string($value) ? mb_substr($value, 0, 1000) : $value;
            }
        }

        return $out;
    }
}
