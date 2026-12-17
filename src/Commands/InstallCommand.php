<?php

namespace Phpguard\Laracheck\Commands;

use Illuminate\Console\Command;
use Phpguard\Laracheck\Support\Db;

class InstallCommand extends Command
{
    protected $signature = 'laracheck:install';

    protected $description = 'Create the laracheck tables and show how to open the dashboard';

    public function handle(): int
    {
        $this->components->info('Creating the laracheck tables…');
        $this->call('migrate', [
            '--path' => Db::migrationsPath(),
            '--realpath' => true,
            '--database' => Db::connectionName(),
            '--force' => true,
        ]);

        $this->newLine();
        $this->components->info('Done. Dashboard: '.route('laracheck.overview'));
        $this->line('  Locally (APP_ENV=local) the dashboard is open. In production let yourself in with one of:');
        $this->line('  • in .env:  LARACHECK_ALLOWED_EMAILS=you@company.com,teammate@company.com');
        $this->line("  • or in AppServiceProvider::boot():  Gate::define('viewLaracheck', fn (\$user) => \$user->is_admin);");
        $this->newLine();
        $this->line('  Threshold alerts and pruning of old data run in the Laravel scheduler (cron: php artisan schedule:run).');
        $this->line('  Frontend errors and session replays: the browser SDK is added to your HTML pages automatically.');
        $this->line('  Check that it works:  php artisan laracheck:test');

        return self::SUCCESS;
    }
}
