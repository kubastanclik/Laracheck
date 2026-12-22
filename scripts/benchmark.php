<?php

/**
 * What laracheck costs one request: the same route served without laracheck, with laracheck on a request
 * left out by sampling, and with laracheck recording it. Each scenario runs in its own PHP process on a
 * fresh Laravel app (Testbench) with in-memory SQLite.
 *
 *   php scripts/benchmark.php [--requests=500] [--queries=50] [--logs=5] [--rounds=3]
 *
 * The scenarios run --rounds times, interleaved, and the median round is shown, so a busy moment of the
 * machine does not decide the result.
 *
 * "request" is the time until the response is ready (what the user waits for), "terminate" the time after
 * it was sent (laracheck stores its data there: PHP-FPM keeps the worker busy, the user does not wait).
 * In-memory SQLite makes the writes cheaper than on a database server over the network: read the
 * "terminate" column as a lower bound.
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\Foundation\Application;
use Phpguard\Laracheck\LaracheckServiceProvider;

require dirname(__DIR__).'/vendor/autoload.php';

$options = getopt('', ['requests:', 'queries:', 'logs:', 'rounds:', 'scenario:']) + ['requests' => 500, 'queries' => 50, 'logs' => 5, 'rounds' => 3];
$requests = max(1, (int) $options['requests']);
$queries = max(0, (int) $options['queries']);
$logs = max(0, (int) $options['logs']);

$scenarios = [
    'off' => ['LARACHECK_ENABLED' => 'false'],
    'not sampled' => ['LARACHECK_ENABLED' => 'true', 'LARACHECK_SAMPLE_RATE' => '0'],
    'recorded' => ['LARACHECK_ENABLED' => 'true', 'LARACHECK_SAMPLE_RATE' => '1'],
];

if (! isset($options['scenario'])) {
    $rounds = max(1, (int) $options['rounds']);
    printf("%d requests x %d rounds, each request with %d SQL queries and %d info logs, PHP %s\n\n", $requests, $rounds, $queries, $logs, PHP_VERSION);

    $results = [];
    for ($round = 0; $round < $rounds; $round++) {
        foreach (array_keys($scenarios) as $name) {
            $command = sprintf('%s %s --scenario=%s --requests=%d --queries=%d --logs=%d',
                escapeshellarg(PHP_BINARY), escapeshellarg(__FILE__), escapeshellarg($name), $requests, $queries, $logs);
            $result = json_decode((string) shell_exec($command), true);
            if (! is_array($result)) {
                fwrite(STDERR, "The {$name} scenario failed.\n");
                exit(1);
            }
            $results[$name][] = $result;
        }
    }

    $median = function (array $runs, string $key) {
        $values = array_column($runs, $key);
        sort($values);

        return $values[intdiv(count($values), 2)];
    };

    printf("%-12s %13s %13s %15s   %s\n", 'scenario', 'request avg', 'request p95', 'terminate avg', 'stored per request');
    $base = null;
    foreach ($results as $name => $runs) {
        $avg = $median($runs, 'request_avg');
        $base ??= $avg;
        $stored = $runs[0]['stored'] ?? null;
        printf("%-12s %10.3f ms %10.3f ms %12.3f ms   %s\n", $name, $avg, $median($runs, 'request_p95'), $median($runs, 'terminate_avg'),
            $stored === null ? '-' : implode(', ', array_map(fn ($k, $v) => round($v / ($requests + 20), 1).' '.$k, array_keys($stored), $stored)));
    }
    printf("\nlaracheck adds to each request: %s\n", implode(', ', array_map(
        fn ($name) => sprintf('%s %+.3f ms', $name, $median($results[$name], 'request_avg') - $base), array_slice(array_keys($results), 1))));
    exit(0);
}

// --- one scenario, in its own process ---

foreach (['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'LARACHECK_BROWSER' => 'false',
    'LARACHECK_UPDATE_CHECK' => 'false'] + $scenarios[$options['scenario']] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $_SERVER[$key] = $value;
}

$app = Application::create(options: ['extra' => ['providers' => [LaracheckServiceProvider::class], 'dont-discover' => ['*']]]);
$app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
$app['config']->set('laracheck.in_app_paths', [__DIR__]);
$app['config']->set('logging.channels.benchmark', ['driver' => 'monolog', 'handler' => Monolog\Handler\NullHandler::class]);
$app['config']->set('logging.default', 'benchmark'); // logs cost only what laracheck adds

ob_start();
$app->make('Illuminate\Contracts\Console\Kernel')->call('migrate', ['--force' => true]);
ob_end_clean();

DB::statement('create table products (id integer primary key, name text, price integer)');
DB::table('products')->insert(array_map(fn ($i) => ['name' => "Product {$i}", 'price' => $i * 100], range(1, 200)));

Route::get('/bench', function () use ($queries, $logs) {
    $total = 0;
    for ($i = 1; $i <= $queries; $i++) {
        $total += (int) DB::table('products')->where('id', $i % 200 + 1)->value('price');
    }
    for ($i = 1; $i <= $logs; $i++) {
        Log::info('Price computed', ['total' => $total, 'step' => $i]);
    }

    return response()->json(['total' => $total]);
});

$kernel = $app->make(Kernel::class);
$times = [];
$terminate = 0.0;

for ($i = 0; $i < $requests + 20; $i++) {
    $request = Request::create('/bench', 'GET');
    $start = hrtime(true);
    $response = $kernel->handle($request);
    $handled = hrtime(true);
    $kernel->terminate($request, $response);
    $done = hrtime(true);

    if ($i >= 20) { // warm-up: opcache, container, first queries
        $times[] = ($handled - $start) / 1e6;
        $terminate += ($done - $handled) / 1e6;
    }
}

sort($times);
echo json_encode([
    'request_avg' => array_sum($times) / count($times),
    'request_p95' => $times[(int) floor(count($times) * 0.95) - 1] ?? end($times),
    'terminate_avg' => $terminate / count($times),
    'memory' => memory_get_peak_usage(true),
    'stored' => $app['config']->get('laracheck.enabled')
        ? ['requests' => DB::table('laracheck_request_events')->count(), 'queries' => DB::table('laracheck_query_events')->count(), 'logs' => DB::table('laracheck_logs')->count()]
        : null,
]);
