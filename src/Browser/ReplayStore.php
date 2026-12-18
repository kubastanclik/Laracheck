<?php

namespace Phpguard\Laracheck\Browser;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Support\Db;
use RuntimeException;
use Throwable;

/**
 * Where session replay chunks live: in the chunk row (base64 of the gzipped JSON, the default) or, with
 * laracheck.browser.replay.storage set to a filesystem disk, in one gzipped file per chunk on that disk.
 * The row always stays: it has the metadata, and the disk and path of the file, so recordings made
 * before the setting changed are still played back and pruned.
 */
class ReplayStore
{
    public const DATABASE = 'database';

    /** The filesystem disk new chunks are written to, null for the database. */
    public static function disk(): ?string
    {
        $storage = trim((string) config('laracheck.browser.replay.storage', self::DATABASE));

        return $storage === '' || $storage === self::DATABASE ? null : $storage;
    }

    /** Folder on the disk, one subfolder per session. */
    public static function folder(): string
    {
        return trim((string) config('laracheck.browser.replay.path', 'laracheck/replays'), '/') ?: 'laracheck/replays';
    }

    /** False when the storage names a disk missing from config/filesystems.php. */
    public static function diskConfigured(): bool
    {
        $disk = self::disk();

        return $disk === null || is_array(config("filesystems.disks.{$disk}"));
    }

    /**
     * Stores one chunk of recorded events (a JSON array).
     *
     * @param  array{session_id: string, seq: int, started_at: int, ended_at: int, events_count: int, bytes: int, occurred_at: string}  $row
     */
    public static function store(array $row, string $json): void
    {
        $gzip = gzencode($json, 6);
        $disk = self::disk();

        if ($disk === null) {
            $payload = base64_encode($gzip);
            Db::table('browser_replay_chunks')->insert($row + ['payload' => $payload, 'stored_bytes' => strlen($payload)]);

            return;
        }

        $path = self::folder().'/'.$row['session_id'].'/'.Str::lower((string) Str::ulid()).'.json.gz';
        if (! Storage::disk($disk)->put($path, $gzip)) {
            throw new RuntimeException("Could not write the replay chunk to the [{$disk}] disk: {$path}");
        }

        try {
            Db::table('browser_replay_chunks')->insert($row + ['payload' => '', 'disk' => $disk, 'path' => $path, 'stored_bytes' => strlen($gzip)]);
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path); // no file without its row

            throw $e;
        }
    }

    /** The events of one chunk as a JSON array, null when it can't be read (e.g. the file is gone). */
    public static function read(object $chunk): ?string
    {
        try {
            $gzip = $chunk->disk
                ? Storage::disk($chunk->disk)->get($chunk->path)
                : (is_string($chunk->payload) ? base64_decode($chunk->payload) : null);
            $json = is_string($gzip) ? gzdecode($gzip) : false;
        } catch (Throwable) {
            return null;
        }

        return is_string($json) ? $json : null;
    }

    /** Deletes these chunks, their files first (used when a recording is trimmed). */
    public static function delete(array $ids): void
    {
        foreach (array_chunk($ids, 500) as $batch) {
            $chunks = Db::table('browser_replay_chunks')->whereIn('id', $batch)->get(['id', 'disk', 'path']);
            foreach ($chunks->whereNotNull('disk')->groupBy('disk') as $disk => $files) {
                if (! Storage::disk($disk)->delete($files->pluck('path')->all())) {
                    throw new RuntimeException("Could not delete replay files from the [{$disk}] disk.");
                }
            }
            Db::table('browser_replay_chunks')->whereIn('id', $chunks->pluck('id'))->delete();
        }
    }

    /**
     * What the recordings take, per place they are stored (null disk: the database), largest first.
     *
     * @return list<array{disk: ?string, chunks: int, bytes: int}>
     */
    public static function usage(): array
    {
        return Db::table('browser_replay_chunks')
            ->selectRaw('disk, count(*) as chunks, sum(stored_bytes) as bytes')
            ->groupBy('disk')->get()
            ->map(fn ($row) => ['disk' => $row->disk, 'chunks' => (int) $row->chunks, 'bytes' => (int) $row->bytes])
            ->sortByDesc('bytes')->values()->all();
    }

    /**
     * Deletes the chunks recorded before $before (null: every recording) with their files. The sessions
     * stay: their page views, requests and errors are kept, only without the replay.
     *
     * @return array{chunks: int, bytes: int}
     */
    public static function prune(?CarbonInterface $before): array
    {
        $deleted = ['chunks' => 0, 'bytes' => 0];
        $sessions = [];

        // in batches so a big table is never locked for long and the file list stays small
        do {
            $chunks = Db::table('browser_replay_chunks')
                ->when($before, fn ($q) => $q->where('occurred_at', '<', $before))
                ->orderBy('id')->limit(1000)
                ->get(['id', 'session_id', 'disk', 'path', 'stored_bytes']);

            // files first: when a disk fails the rows stay, so nothing is left behind unreachable
            foreach ($chunks->whereNotNull('disk')->groupBy('disk') as $disk => $files) {
                if (! Storage::disk($disk)->delete($files->pluck('path')->all())) {
                    throw new RuntimeException("Could not delete replay files from the [{$disk}] disk.");
                }
            }
            Db::table('browser_replay_chunks')->whereIn('id', $chunks->pluck('id'))->delete();

            foreach ($chunks as $chunk) {
                $sessions[$chunk->session_id] ??= [];
                if ($chunk->disk) {
                    $sessions[$chunk->session_id][$chunk->disk.'|'.dirname($chunk->path)] = [$chunk->disk, dirname($chunk->path)];
                }
            }
            $deleted['chunks'] += $chunks->count();
            $deleted['bytes'] += (int) $chunks->sum('stored_bytes');
        } while ($chunks->count() === 1000);

        // sessions left without any chunk: no replay to offer, and their (now empty) folders can go
        foreach (array_chunk(array_keys($sessions), 500) as $ids) {
            $kept = Db::table('browser_replay_chunks')->whereIn('session_id', $ids)->distinct()->pluck('session_id')->all();
            $emptied = array_values(array_diff($ids, $kept));
            Db::table('browser_sessions')->whereIn('id', $emptied)->update(['has_replay' => false, 'replay_bytes' => 0]);

            foreach ($emptied as $id) {
                foreach ($sessions[$id] as [$disk, $folder]) {
                    try {
                        Storage::disk($disk)->deleteDirectory($folder);
                    } catch (Throwable) {
                        // only an empty folder left behind
                    }
                }
            }
        }

        return $deleted;
    }
}
