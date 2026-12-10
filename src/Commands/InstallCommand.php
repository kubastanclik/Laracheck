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
        $this->components->info('Tworzę tabele laracheck…');
        $this->call('migrate', [
            '--path' => Db::migrationsPath(),
            '--realpath' => true,
            '--database' => Db::connectionName(),
            '--force' => true,
        ]);

        $this->newLine();
        $this->components->info('Gotowe. Panel: '.route('laracheck.overview'));
        $this->line('  Lokalnie (APP_ENV=local) panel jest otwarty. Na produkcji wpuść siebie jedną z metod:');
        $this->line('  • w .env:  LARACHECK_ALLOWED_EMAILS=ty@firma.pl,kolega@firma.pl');
        $this->line("  • albo w AppServiceProvider::boot():  Gate::define('viewLaracheck', fn (\$user) => \$user->is_admin);");
        $this->newLine();
        $this->line('  Alerty progowe i czyszczenie starych danych działają przez scheduler Laravela (cron: php artisan schedule:run).');
        $this->line('  Sprawdź działanie:  php artisan laracheck:test');

        return self::SUCCESS;
    }
}
