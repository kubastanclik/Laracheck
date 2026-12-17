<?php

namespace Phpguard\Laracheck\Commands;

use Illuminate\Console\Command;
use Phpguard\Laracheck\Recorder;
use Phpguard\Laracheck\Storage\DatabaseStorage;
use Phpguard\Laracheck\Support\Db;
use RuntimeException;

class TestCommand extends Command
{
    protected $signature = 'laracheck:test';

    protected $description = 'Record a test exception to check that laracheck works';

    public function handle(Recorder $recorder): int
    {
        if (! $recorder->enabled()) {
            $this->error('laracheck is disabled (LARACHECK_ENABLED=false).');

            return self::FAILURE;
        }

        if (! Db::installed()) {
            $this->error('The laracheck tables are missing. Run: php artisan laracheck:install');

            return self::FAILURE;
        }

        DatabaseStorage::$lastError = null;
        $recorder->captureException(new RuntimeException('Test exception from php artisan laracheck:test'), ['command' => 'laracheck:test']);
        $recorder->flush();

        if (DatabaseStorage::$lastError) {
            $this->error('Could not store it: '.DatabaseStorage::$lastError->getMessage());

            return self::FAILURE;
        }

        $this->info('Test exception stored. See: '.route('laracheck.issues.index'));

        return self::SUCCESS;
    }
}
