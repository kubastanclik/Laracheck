<?php

namespace Phpguard\Laracheck\Commands;

use Illuminate\Console\Command;
use Phpguard\Laracheck\Alerts\ThresholdEvaluator;

class AlertsCommand extends Command
{
    protected $signature = 'laracheck:alerts';

    protected $description = 'Evaluate laracheck threshold alert rules and send notifications';

    public function handle(ThresholdEvaluator $evaluator): int
    {
        $this->info('Alert rules fired: '.$evaluator->evaluate());

        return self::SUCCESS;
    }
}
