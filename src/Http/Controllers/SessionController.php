<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Phpguard\Laracheck\Browser\ReplayStore;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\I18n;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Websockets\CloseCodes;

/** Browser sessions: what a user did, with the replay, page views, requests and errors on one timeline. */
class SessionController extends Controller
{
    public const FILTERS = ['all', 'errors', 'replay'];

    public function index(Request $request): View
    {
        $period = Period::fromRequest($request);
        $search = trim((string) $request->query('q'));
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : 'all';

        $sessions = Db::search(Db::table('browser_sessions')->where('last_seen_at', '>=', $period->since),
            ['id', 'entry_url', 'user_id', 'user_agent', 'ip'], $search)
            ->when($filter === 'errors', fn ($q) => $q->where('errors_count', '>', 0))
            ->when($filter === 'replay', fn ($q) => $q->where('has_replay', true))
            ->orderByDesc('last_seen_at')
            ->paginate(30)->withQueryString();

        return view('laracheck::sessions.index', compact('sessions', 'period', 'search', 'filter'));
    }

    public function show(string $id): View
    {
        abort_unless(Str::isUuid($id), 404);
        $session = Db::table('browser_sessions')->where('id', strtolower($id))->first();
        abort_unless($session, 404);

        $timeline = $this->timeline($session);
        $replayStart = Db::table('browser_replay_chunks')->where('session_id', $session->id)->min('started_at');

        return view('laracheck::sessions.show', [
            'session' => $session,
            'timeline' => $timeline,
            // "0:00" of the timeline = the start of the recording (or the first event)
            'origin' => (int) min(array_filter([$replayStart, $timeline[0]['at'] ?? null], fn ($v) => $v !== null) ?: [0]),
        ]);
    }

    /**
     * All recorded browser events of the session as one JSON array, in recording order. Streamed one
     * chunk at a time: a long recording never has to fit in PHP's memory at once.
     */
    public function replay(string $id): StreamedResponse
    {
        abort_unless(Str::isUuid($id), 404);

        // ids only: with buffered MySQL queries even a cursor would load every payload up front
        $chunks = Db::table('browser_replay_chunks')->where('session_id', strtolower($id))
            ->orderBy('started_at')->orderBy('seq')->orderBy('id')->pluck('id');

        return response()->stream(function () use ($chunks) {
            echo '[';
            $first = true;
            foreach ($chunks as $chunkId) {
                $chunk = Db::table('browser_replay_chunks')->where('id', $chunkId)->first(['disk', 'path', 'payload']);
                $json = $chunk ? ReplayStore::read($chunk) : null;
                unset($chunk);
                if (is_string($json) && strlen($json) > 2) {
                    echo $first ? '' : ',', substr($json, 1, -1); // each chunk is a JSON array: join their contents
                    $first = false;
                }
                unset($json);
                flush();
            }
            echo ']';
        }, 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'private, max-age=60',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Page views, server requests, errors and WebSocket connections of the session, oldest first. "at" is the browser-clock
     * time in ms, the same clock the replay uses, so every entry can seek the player.
     */
    private function timeline(object $session): array
    {
        $skew = (int) $session->clock_skew_ms;
        $at = fn ($time) => Carbon::parse($time)->getTimestampMs() - $skew;
        $items = [];

        $pageViews = Db::table('browser_page_views')->where('session_id', $session->id)->orderBy('occurred_at')->limit(500)->get();
        $requests = Db::table('request_events')->where(fn ($q) => $q->where('session_id', $session->id)
            ->orWhereIn('trace_id', $pageViews->pluck('trace_id')->filter()->all()))
            ->orderBy('occurred_at')->limit(500)->get()->keyBy('trace_id');

        foreach ($pageViews as $view) {
            $request = $view->trace_id ? $requests->pull($view->trace_id) : null;
            $items[] = [
                'kind' => 'page', 'at' => $at($view->occurred_at), 'time' => $view->occurred_at,
                'title' => $view->title ?: $view->url, 'detail' => $view->url,
                'status' => $request?->status_code, 'duration' => $request?->duration_ms,
                'url' => $request ? route('laracheck.traces.show', $request->trace_id) : null,
            ];
        }

        foreach ($requests as $request) {
            $items[] = [
                // stored when the response was ready: place it where it started
                'kind' => 'request', 'at' => $at($request->occurred_at) - (int) round((float) $request->duration_ms), 'time' => $request->occurred_at,
                'title' => $request->method.' '.($request->route ?? parse_url($request->url, PHP_URL_PATH)), 'detail' => $request->url,
                'status' => $request->status_code, 'duration' => $request->duration_ms,
                'url' => route('laracheck.traces.show', $request->trace_id),
            ];
        }

        $errors = Db::table('issue_events as e')->join(Db::name('issues').' as i', 'i.id', '=', 'e.issue_id')
            ->where('e.session_id', $session->id)
            ->select('e.id', 'e.issue_id', 'e.occurred_at', 'e.payload', 'i.exception_class', 'i.message', 'i.platform')
            ->orderBy('e.occurred_at')->limit(500)->get();

        foreach ($errors as $error) {
            $items[] = [
                'kind' => 'error', 'at' => $at($error->occurred_at), 'time' => $error->occurred_at,
                'title' => $error->exception_class, 'platform' => $error->platform,
                'detail' => json_decode((string) $error->payload, true)['exception']['message'] ?? $error->message,
                'url' => route('laracheck.issues.show', [$error->issue_id, 'event' => $error->id]),
            ];
        }

        // WebSocket connections of the page: when they connected, and when (and why) they closed
        $sockets = Db::table('websocket_connections')->where('session_id', $session->id)->orderBy('occurred_at')->limit(200)->get();
        foreach ($sockets as $socket) {
            if ($socket->opened_at) {
                $items[] = [
                    'kind' => 'socket', 'at' => $at($socket->opened_at), 'time' => $socket->opened_at,
                    'title' => I18n::t('Connected to :host', ['host' => $socket->host]), 'detail' => $socket->url, 'url' => null,
                ];
            }
            if ($socket->closed_at || ! $socket->opened_at) {
                $bad = CloseCodes::isAbnormal($socket->close_code !== null ? (int) $socket->close_code : null, (bool) $socket->failed);
                $items[] = [
                    'kind' => 'socket', 'bad' => $bad, 'at' => $at($socket->closed_at ?? $socket->occurred_at), 'time' => $socket->closed_at ?? $socket->occurred_at,
                    'title' => $socket->opened_at
                        ? I18n::t('Disconnected from :host', ['host' => $socket->host]).($socket->close_code ? ' · '.$socket->close_code : '')
                        : I18n::t('Could not connect to :host', ['host' => $socket->host]),
                    'detail' => $socket->opened_at ? CloseCodes::label($socket->close_code !== null ? (int) $socket->close_code : null) : $socket->url,
                    'url' => null,
                ];
            }
        }

        usort($items, fn ($a, $b) => $a['at'] <=> $b['at']);

        return $items;
    }
}
