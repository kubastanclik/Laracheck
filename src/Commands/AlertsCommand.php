<?php

namespace Phpguard\Laracheck\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Phpguard\Laracheck\Alerts\ThresholdEvaluator;
use Phpguard\Laracheck\Scheduling\ScheduleMonitor;

class AlertsCommand extends Command
{
    protected $signature = 'laracheck:alerts';

    protected $description = 'Evaluate laracheck threshold alert rules and send notifications';

    public function handle(ThresholdEvaluator $evaluator, ScheduleMonitor $monitor, Schedule $schedule): int
    {
        // heartbeat, schedule snapshot and missed runs first: "missed runs" rules count them right away
        $monitor->tick($schedule);
        // "errors only" recordings of sessions that ended: trimmed to the moments around errors, or deleted
        app(\Phpguard\Laracheck\Browser\ReplayTrimmer::class)->run();

        $this->info('Alert rules fired: '.$evaluator->evaluate());

        return self::SUCCESS;
    }
}
