<?php

namespace Phpguard\Laracheck\Browser;

use Carbon\Carbon;
use Phpguard\Laracheck\Support\Db;
use Throwable;

/**
 * Finishes "errors only" recordings once their session has ended (run every minute by laracheck:alerts):
 * no error in the session (JavaScript or a PHP exception of its requests) → the recording is deleted;
 * otherwise only the windows around the errors stay.
 *
 * A replay can only start at a full snapshot, so each kept window starts at the last full snapshot before
 * it (the SDK takes one every 20 s in this mode). Chunks are read one at a time: a long recording never
 * has to fit in memory.
 */
class ReplayTrimmer
{
    private const BATCH = 50;

    private const CHUNK_EVENTS = 2000;

    /** Clock noise between browser and server times. */
    private const TOLERANCE_MS = 500;

    /** @return int sessions finished */
    public function run(): int
    {
        try {
            $idleSince = now()->subSeconds(ReplayPolicy::after() + 120)->format('Y-m-d H:i:s.v');
            $sessions = Db::table('browser_sessions')->where('replay_policy', 'errors')->whereNull('replay_finalized_at')
                ->where('last_seen_at', '<', $idleSince)->orderBy('last_seen_at')->limit(self::BATCH)->get();
        } catch (Throwable) {
            return 0; // not migrated yet
        }

        foreach ($sessions as $session) {
            try {
                $this->finish($session);
            } catch (Throwable) {
                // try again next minute
            }
        }

        return $sessions->count();
    }

    private function finish(object $session): void
    {
        $skew = (int) $session->clock_skew_ms;
        $errors = Db::table('issue_events')->where('session_id', $session->id)->pluck('occurred_at')
            ->map(fn ($at) => Carbon::parse($at)->getTimestampMs() - $skew)->sort()->values()->all();

        $windows = $this->windows($errors, ReplayPolicy::before() * 1000, ReplayPolicy::after() * 1000);
        $oldChunks = Db::table('browser_replay_chunks')->where('session_id', $session->id)
            ->orderBy('started_at')->orderBy('seq')->orderBy('id')->pluck('id')->all();

        $kept = $windows ? $this->keep($oldChunks, $windows, $session->id) : 0;

        ReplayStore::delete($oldChunks); // after the kept part was written: a failure never loses it

        Db::table('browser_sessions')->where('id', $session->id)->update([
            'has_replay' => $kept > 0,
            'replay_bytes' => $kept,
            'replay_finalized_at' => now(),
        ]);
    }

    /** @return list<array{0: int, 1: int}> merged [from, to] windows in browser-clock ms */
    private function windows(array $errors, int $before, int $after): array
    {
        $windows = [];
        foreach ($errors as $at) {
            [$from, $to] = [$at - $before - self::TOLERANCE_MS, $at + $after + self::TOLERANCE_MS];
            $last = count($windows) - 1;
            if ($last >= 0 && $from <= $windows[$last][1]) {
                $windows[$last][1] = max($windows[$last][1], $to);
            } else {
                $windows[] = [$from, $to];
            }
        }

        return $windows;
    }

    /** Writes the kept events as new chunks; returns their size in bytes. */
    private function keep(array $chunkIds, array $windows, string $session): int
    {
        $prefix = [];     // events since the last full snapshot: what a window needs to start playing
        $emitting = false;
        $out = [];
        $bytes = 0;
        $seq = 0;

        $flush = function (bool $all = false) use (&$out, &$bytes, &$seq, $session) {
            while (count($out) >= self::CHUNK_EVENTS || ($all && $out !== [])) {
                $part = array_splice($out, 0, self::CHUNK_EVENTS);
                $json = json_encode($part, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                $timestamps = array_column($part, 'timestamp');
                ReplayStore::store([
                    'session_id' => $session,
                    'seq' => 1_000_000 + $seq++, // after any chunk that might still arrive late
                    'started_at' => (int) min($timestamps),
                    'ended_at' => (int) max($timestamps),
                    'events_count' => count($part),
                    'bytes' => strlen($json),
                    'occurred_at' => now()->format('Y-m-d H:i:s.v'),
                ], $json);
                $bytes += strlen($json);
            }
        };

        foreach ($chunkIds as $id) {
            $chunk = Db::table('browser_replay_chunks')->where('id', $id)->first(['disk', 'path', 'payload']);
            $json = $chunk ? ReplayStore::read($chunk) : null;
            $events = is_string($json) ? json_decode($json, true) : null;
            unset($chunk, $json);

            foreach (is_array($events) ? $events : [] as $event) {
                $type = (int) ($event['type'] ?? -1);
                $at = (int) ($event['timestamp'] ?? 0);

                if ($type === 4) {            // Meta: a new page or checkout begins
                    $prefix = [$event];
                } elseif ($type === 2) {      // FullSnapshot (right after its Meta)
                    $prefix = ($prefix && (int) ($prefix[count($prefix) - 1]['type'] ?? -1) === 4) ? [$prefix[count($prefix) - 1], $event] : [$event];
                } else {
                    $prefix[] = $event;
                }

                $inside = $this->inside($at, $windows);
                if ($inside && ! $emitting) {
                    array_push($out, ...$prefix); // the snapshot the window starts from, up to this event
                    $emitting = true;
                } elseif ($inside) {
                    $out[] = $event;
                } else {
                    $emitting = false;
                }
                $flush();
            }
        }
        $flush(true);

        return $bytes;
    }

    private function inside(int $at, array $windows): bool
    {
        foreach ($windows as [$from, $to]) {
            if ($at >= $from && $at <= $to) {
                return true;
            }
        }

        return false;
    }
}
