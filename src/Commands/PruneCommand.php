<?php

namespace Phpguard\Laracheck\Commands;

use Illuminate\Console\Command;
use Phpguard\Laracheck\Browser\ReplayStore;
use Phpguard\Laracheck\Support\Db;

class PruneCommand extends Command
{
    protected $signature = 'laracheck:prune {--days= : Override laracheck.retention_days}';

    protected $description = 'Delete laracheck events older than the retention period (issues are kept)';

    private const TABLES = ['issue_events', 'request_events', 'query_events', 'outgoing_request_events',
        'job_events', 'scheduled_task_events', 'notification_events', 'logs', 'security_events', 'broadcasts', 'websocket_connections'];

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('laracheck.retention_days', 14));
        $cutoff = now()->subDays($days);

        foreach (self::TABLES as $table) {
            $deleted = 0;
            // In chunks so big tables are never locked for long.
            do {
                $ids = Db::table($table)->where('occurred_at', '<', $cutoff)->limit(5000)->pluck('id');
                $deleted += $ids->isEmpty() ? 0 : Db::table($table)->whereIn('id', $ids)->delete();
            } while ($ids->count() === 5000);

            $this->line("{$table}: {$deleted}");
        }

        // "errors only" recordings of ended sessions first, then the old ones.
        app(\Phpguard\Laracheck\Browser\ReplayTrimmer::class)->run();

        // Replay recordings, with their files when they are stored on a disk.
        $replays = ReplayStore::prune($cutoff);
        $this->line("browser_replay_chunks: {$replays['chunks']}");

        // Browser sessions with their page views.
        foreach (['web_vitals' => 'occurred_at', 'browser_page_views' => 'occurred_at', 'browser_sessions' => 'last_seen_at'] as $table => $column) {
            $deleted = 0;
            do {
                $ids = Db::table($table)->where($column, '<', $cutoff)->limit(5000)->pluck('id');
                $deleted += $ids->isEmpty() ? 0 : Db::table($table)->whereIn('id', $ids)->delete();
            } while ($ids->count() === 5000);

            $this->line("{$table}: {$deleted}");
        }

        // Migration history is small and worth keeping: a year at least.
        $keep = now()->subDays(max($days, 365));
        $runs = Db::table('migration_runs')->where('occurred_at', '<', $keep)->pluck('id');
        foreach ($runs->chunk(500) as $ids) {
            Db::table('migration_steps')->whereIn('run_id', $ids->all())->delete();
            Db::table('migration_runs')->whereIn('id', $ids->all())->delete();
        }
        $this->line("migration_runs: {$runs->count()}");

        Db::table('alert_notifications')->where('created_at', '<', now()->subDays(max($days, 30)))->delete();

        return self::SUCCESS;
    }
}
