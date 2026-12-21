<?php

namespace Phpguard\Laracheck;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Bus\Dispatcher as BusDispatcher;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Phpguard\Laracheck\Commands\AlertsCommand;
use Phpguard\Laracheck\Commands\DeployCommand;
use Phpguard\Laracheck\Commands\DigestCommand;
use Phpguard\Laracheck\Commands\InstallCommand;
use Phpguard\Laracheck\Commands\PruneCommand;
use Phpguard\Laracheck\Commands\TestCommand;
use Phpguard\Laracheck\Commands\UpdateCommand;
use Phpguard\Laracheck\Browser\Injector;
use Phpguard\Laracheck\Http\Middleware\ApplyPreferences;
use Phpguard\Laracheck\Http\Middleware\Authorize;
use Phpguard\Laracheck\Http\Middleware\TrackRequest;
use Phpguard\Laracheck\Migrations\MigrationMonitor;
use Phpguard\Laracheck\Storage\DatabaseStorage;
use Phpguard\Laracheck\Storage\Storage;
use Phpguard\Laracheck\Support\ExceptionSerializer;
use Phpguard\Laracheck\Support\Paths;
use Phpguard\Laracheck\Support\RequestSerializer;
use Phpguard\Laracheck\Support\Stats;
use Phpguard\Laracheck\Websockets\TrackBroadcasts;
use Throwable;

class LaracheckServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/laracheck.php', 'laracheck');

        $this->app->singleton(Paths::class, fn ($app) => new Paths((array) $app['config']->get('laracheck.in_app_paths', [base_path()])));
        $this->app->singleton(Storage::class, DatabaseStorage::class);
        $this->app->singleton(Recorder::class, fn ($app) => new Recorder(
            $app,
            $app->make(Storage::class),
            $app->make(Paths::class),
            new ExceptionSerializer($app->make(Paths::class)),
            new RequestSerializer((array) $app['config']->get('laracheck')),
        ));
        $this->app->singleton(EventSubscriber::class);
        $this->app->singleton(MigrationMonitor::class);
    }

    public function boot(): void
    {
        $config = $this->app['config'];
        if ($config->get('laracheck.enabled') === null) {
            // Default: on, except while the app's own test suite runs.
            $config->set('laracheck.enabled', ! $this->app->runningUnitTests());
        }

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'laracheck');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'laracheck');
        Blade::directive('laracheckBrowser', fn () => '<?php echo app('.Injector::class.'::class)->tag(); ?>');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->registerRoutes();
        $this->registerSqliteFunctions();

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/laracheck.php' => config_path('laracheck.php')], 'laracheck-config');
            $this->commands([InstallCommand::class, TestCommand::class, AlertsCommand::class, PruneCommand::class, UpdateCommand::class, DeployCommand::class, DigestCommand::class]);
        }

        if ($config->get('laracheck.schedule', true)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('laracheck:alerts')->everyMinute()->withoutOverlapping()->runInBackground();
                $schedule->command('laracheck:prune')->dailyAt('03:15')->withoutOverlapping();
                if (config('laracheck.digest.emails')) {
                    $schedule->command('laracheck:digest')->weeklyOn((int) config('laracheck.digest.day', 1), (string) config('laracheck.digest.time', '08:00'));
                }
            });
        }

        if (! $config->get('laracheck.enabled')) {
            return;
        }

        $this->app['events']->subscribe(EventSubscriber::class);
        $this->app['events']->subscribe(MigrationMonitor::class);

        $this->callAfterResolving(ExceptionHandler::class, function ($handler) {
            if (method_exists($handler, 'reportable')) {
                // Runs only for exceptions Laravel decides to report (respects dontReport / ShouldntReport).
                $handler->reportable(function (Throwable $e) {
                    $this->app->make(MigrationMonitor::class)->exception($e); // a migration that failed on older Laravel
                    $this->app->make(Recorder::class)->captureException($e, handled: false);
                });
            }
        });

        if ($this->app->bound(HttpKernel::class)) {
            $kernel = $this->app->make(HttpKernel::class);
            if (method_exists($kernel, 'prependMiddleware')) {
                $kernel->prependMiddleware(TrackRequest::class);
            }
        }

        // Broadcasts (Reverb, Pusher, Ably...) run as BroadcastEvent commands on the bus: time them there,
        // keeping whatever pipes the app set itself.
        $this->callAfterResolving(BusDispatcher::class, function ($bus) {
            if (! method_exists($bus, 'pipeThrough')) {
                return;
            }
            $pipes = property_exists($bus, 'pipes') ? (fn () => $this->pipes)->call($bus) : [];
            if (! in_array(TrackBroadcasts::class, $pipes, true)) {
                $bus->pipeThrough([...$pipes, TrackBroadcasts::class]);
            }
        });

        // Octane: one trace per request.
        $this->app['events']->listen('Laravel\Octane\Events\RequestReceived', fn () => $this->app->make(Recorder::class)->startTrace());

        // Runs after the response was sent to the browser (fastcgi_finish_request), so users never wait for it.
        $this->app->terminating(function () {
            $this->app->make(MigrationMonitor::class)->terminating();
            $this->app->make(Recorder::class)->flush();
        });
    }

    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $prefix = trim((string) config('laracheck.path', 'laracheck'), '/');

        Route::group([
            'domain' => config('laracheck.domain'),
            'prefix' => $prefix,
            'middleware' => [...(array) config('laracheck.middleware', ['web']), Authorize::class, ApplyPreferences::class],
            'as' => 'laracheck.',
        ], fn () => $this->loadRoutesFrom(__DIR__.'/../routes/web.php'));

        // The browser SDK's script and ingest endpoint live on the app's own domain, next to its pages.
        Route::group(['prefix' => $prefix, 'as' => 'laracheck.'], fn () => $this->loadRoutesFrom(__DIR__.'/../routes/browser.php'));
    }

    /** SQLite has no percentile aggregate: register one. Must never break boot (e.g. no database file yet). */
    private function registerSqliteFunctions(): void
    {
        $register = function (Connection $connection) {
            if ($connection->getDriverName() !== 'sqlite') {
                return;
            }

            try {
                Stats::registerSqliteFunctions($connection->getPdo());
            } catch (Throwable) {
                // no usable database yet
            }
        };

        $this->app['events']->listen(ConnectionEstablished::class, fn (ConnectionEstablished $event) => $register($event->connection));

        $this->app->afterResolving('db', function () use ($register) {
            foreach (DB::getConnections() as $connection) {
                $register($connection);
            }
        });
        if ($this->app->resolved('db')) {
            foreach (DB::getConnections() as $connection) {
                $register($connection);
            }
        }
    }
}
