<?php

namespace Phpguard\Laracheck\Scheduling;

use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Alerts\AlertDispatcher;
use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Storage\Storage;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\I18n;
use Throwable;

/**
 * Watches the app's own schedule from inside laracheck:alerts (which the scheduler runs every minute):
 *  - keeps a snapshot of the scheduled tasks for the dashboard (the schedule is only defined in console);
 *  - records a "missed" run when a task was due and neither started nor finished;
 *  - leaves a heartbeat, so web traffic and the dashboard notice when the scheduler itself stopped.
 */
class ScheduleMonitor
{
    public const HEARTBEAT = 'laracheck:scheduler-heartbeat';

    private const SNAPSHOT = 'laracheck:schedule';

    private const WATCH_SINCE = 'laracheck:schedule-watch-since';

    /** A run counts as missed this long after it was due (schedule:run may start a little late). */
    private const GRACE_SECONDS = 90;

    /** No heartbeat for this long: the scheduler is not running. */
    public const STALE_SECONDS = 300;

    public function __construct(private Storage $storage, private AlertDispatcher $dispatcher) {}

    /** Run by laracheck:alerts. */
    public function tick(Schedule $schedule): void
    {
        $now = CarbonImmutable::now();
        Cache::forever(self::HEARTBEAT, $now->getTimestamp());
        Cache::add(self::WATCH_SINCE, $now->getTimestamp(), now()->addYears(5));

        $tasks = [];
        foreach ($schedule->events() as $event) {
            $name = TaskName::of($event);
            if (TaskName::isOwn($name) || ! $event->runsInEnvironment(app()->environment())) {
                continue;
            }

            $tasks[$name] = [
                'task' => $name,
                'expression' => $event->getExpression(),
                'description' => $event->description,
                'timezone' => (string) ($event->timezone ?: config('app.timezone')),
                'next_run_at' => $this->nextRun($event)?->toIso8601String(),
            ];

            $this->detectMissed($event, $name, $now);
        }

        Cache::forever(self::SNAPSHOT, ['captured_at' => $now->toIso8601String(), 'tasks' => array_values($tasks)]);
    }

    /** @return array{captured_at: string, tasks: list<array>}|null */
    public function snapshot(): ?array
    {
        $snapshot = Cache::get(self::SNAPSHOT);

        return is_array($snapshot) ? $snapshot : null;
    }

    /** null: laracheck:alerts never ran here; otherwise seconds since it last ran. */
    public function secondsSinceHeartbeat(): ?int
    {
        $beat = Cache::get(self::HEARTBEAT);

        return is_numeric($beat) ? max(0, now()->getTimestamp() - (int) $beat) : null;
    }

    public function isDown(): bool
    {
        $age = $this->secondsSinceHeartbeat();

        return $age !== null && $age > self::STALE_SECONDS;
    }

    /** Remembered by EventSubscriber when a task starts, so long tasks are not reported as missed. */
    public static function taskStarted(string $name): void
    {
        Cache::put('laracheck:task-started:'.md5($name), now()->getTimestamp(), now()->addDays(2));
    }

    /**
     * Called after app requests (at most every 5 minutes): the scheduler cannot report its own death.
     */
    public function checkFromTraffic(): void
    {
        if (! config('laracheck.schedule', true) || ! Cache::add('laracheck:heartbeat-check', true, now()->addMinutes(5))) {
            return;
        }

        try {
            if (! $this->isDown()) {
                return;
            }

            $minutes = (int) floor($this->secondsSinceHeartbeat() / 60);
            AlertRule::where('type', 'scheduler_down')->where('enabled', true)->get()
                ->reject->isCoolingDown()
                ->each(fn (AlertRule $rule) => $this->dispatcher->send(
                    $rule,
                    I18n::t(':app: the scheduler is not running', ['app' => config('app.name')]),
                    I18n::t('Scheduled tasks have not run for :minutes minutes. Check the cron entry: * * * * * php artisan schedule:run', ['minutes' => $minutes]),
                    route('laracheck.scheduled'),
                ));
        } catch (Throwable) {
            // never let monitoring break the application
        }
    }

    private function detectMissed(Event $event, string $name, CarbonImmutable $now): void
    {
        $due = $this->previousRun($event, $now);
        $since = (int) Cache::get(self::WATCH_SINCE, $now->getTimestamp());

        if ($due === null || $due->getTimestamp() < $since || $now->getTimestamp() - $due->getTimestamp() < self::GRACE_SECONDS) {
            return;
        }

        $from = $due->subMinute();
        $started = (int) Cache::get('laracheck:task-started:'.md5($name), 0);
        if ($started >= $from->getTimestamp()) {
            return;
        }

        $seen = Db::table('scheduled_task_events')->where('task', $name)
            ->where('occurred_at', '>=', $from->format('Y-m-d H:i:s'))->exists();
        if ($seen) {
            return;
        }

        $this->storage->store([
            'environment' => config('laracheck.environment'),
            'release' => config('laracheck.release'),
            'server' => config('laracheck.server'),
            'events' => [[
                'type' => 'scheduled_task',
                'trace_id' => (string) Str::uuid(),
                'timestamp' => $due->getTimestamp(),
                'task' => $name,
                'expression' => $event->getExpression(),
                'status' => 'missed',
                'exit_code' => null,
                'duration_ms' => 0,
            ]],
        ]);
    }

    private function previousRun(Event $event, CarbonImmutable $now): ?CarbonImmutable
    {
        try {
            $timezone = $event->timezone ?: config('app.timezone');
            $date = (new CronExpression($event->getExpression()))->getPreviousRunDate($now->toDateTime(), 0, true, (string) $timezone);

            return CarbonImmutable::instance($date)->setTimezone($now->getTimezone());
        } catch (Throwable) {
            return null;
        }
    }

    private function nextRun(Event $event): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::instance($event->nextRunDate());
        } catch (Throwable) {
            return null;
        }
    }
}
