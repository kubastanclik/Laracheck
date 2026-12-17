<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Artisan;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\I18n;

/** One-click table creation from the dashboard, for when `php artisan laracheck:install` was skipped. */
class InstallController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        Artisan::call('migrate', [
            '--path' => Db::migrationsPath(),
            '--realpath' => true,
            '--database' => Db::connectionName(),
            '--force' => true,
        ]);

        return redirect()->route('laracheck.overview')->with('status', I18n::t('Tables created. laracheck is now collecting data.'));
    }
}
