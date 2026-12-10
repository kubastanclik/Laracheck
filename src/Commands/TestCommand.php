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
            $this->error('laracheck jest wyłączony (LARACHECK_ENABLED=false).');

            return self::FAILURE;
        }

        if (! Db::installed()) {
            $this->error('Brak tabel laracheck. Uruchom: php artisan laracheck:install');

            return self::FAILURE;
        }

        DatabaseStorage::$lastError = null;
        $recorder->captureException(new RuntimeException('Testowy wyjątek z php artisan laracheck:test'), ['command' => 'laracheck:test']);
        $recorder->flush();

        if (DatabaseStorage::$lastError) {
            $this->error('Nie udało się zapisać: '.DatabaseStorage::$lastError->getMessage());

            return self::FAILURE;
        }

        $this->info('Zapisano testowy wyjątek. Zobacz: '.route('laracheck.issues.index'));

        return self::SUCCESS;
    }
}
