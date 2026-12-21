<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;
use Phpguard\Laracheck\Support\Stats;
use Phpguard\Laracheck\Websockets\CloseCodes;
use Phpguard\Laracheck\Websockets\Setup;

/** "WebSockets" (beta): what the app broadcast, how channel authorization went and what browsers saw. */
class WebsocketController extends Controller
{
    public function __invoke(Request $request): View
    {
        $period = Period::fromRequest($request);
        $broadcasts = fn () => Db::table('broadcasts')->where('occurred_at', '>=', $period->since);
        $connections = fn () => Db::table('websocket_connections')->where('occurred_at', '>=', $period->since);
        $auth = fn () => Db::table('request_events')->where('occurred_at', '>=', $period->since)->where('route', 'like', '%broadcasting/auth');

        $normal = implode(',', CloseCodes::NORMAL);
        $abnormal = "(failed = ? or (close_code is not null and close_code not in ({$normal})))";
        $p95 = Stats::percentileSql('duration_ms', 0.95);

        $sent = $broadcasts()->selectRaw('count(*) as total, sum(case when failed = ? then 1 else 0 end) as failed', [true])->first();
        $seen = $connections()->selectRaw("count(*) as total, sum(case when {$abnormal} then 1 else 0 end) as abnormal, "
            .'sum(messages_in) as messages_in, sum(messages_out) as messages_out, count(distinct session_id) as sessions', [true])->first();
        $authorized = $auth()->selectRaw("count(*) as total, sum(case when status_code = 403 then 1 else 0 end) as denied, "
            .'sum(case when status_code >= 500 then 1 else 0 end) as errors, '.$p95.' as p95')->first();

        return view('laracheck::websockets', [
            'period' => $period,
            'setup' => Setup::detect(),
            'stats' => [
                'broadcasts' => (int) $sent->total,
                'failed' => (int) $sent->failed,
                'p95' => $broadcasts()->value(Stats::percentile('duration_ms', 0.95)),
                'connections' => (int) $seen->total,
                'abnormal' => (int) $seen->abnormal,
                'sessions' => (int) $seen->sessions,
                'messages_in' => (int) $seen->messages_in,
                'messages_out' => (int) $seen->messages_out,
            ],
            'auth' => $authorized,
            'broadcastSeries' => Stats::series($broadcasts(), $period),
            'connectionSeries' => Stats::series($connections(), $period),
            'events' => $broadcasts()
                ->selectRaw("event, count(*) as total, sum(case when failed = ? then 1 else 0 end) as failed, {$p95} as p95, "
                    .'avg(payload_bytes) as payload, max(channels) as channels, max(occurred_at) as last_seen', [true])
                ->groupBy('event')->orderByDesc('total')->limit(50)->get(),
            'hosts' => $connections()
                ->selectRaw("host, count(*) as total, sum(case when {$abnormal} then 1 else 0 end) as abnormal, "
                    .'avg(duration_ms) as duration, sum(messages_in) as messages_in, sum(messages_out) as messages_out, '
                    .'sum(bytes_in) as bytes_in, max(occurred_at) as last_seen', [true])
                ->groupBy('host')->orderByDesc('total')->limit(20)->get(),
            'codes' => $connections()->whereNotNull('close_code')
                ->selectRaw('close_code, count(*) as total')->groupBy('close_code')->orderByDesc('total')->limit(12)->get(),
            'disconnects' => $connections()->whereRaw($abnormal, [true])
                ->orderByDesc('occurred_at')->limit(20)->get(),
            'failures' => $broadcasts()->where('failed', true)->orderByDesc('occurred_at')->limit(10)->get(),
        ]);
    }
}
