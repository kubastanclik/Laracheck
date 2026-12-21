<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Phpguard\Laracheck\Migrations\MigrationStatus;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;

/** "Migrations" (beta): runs of php artisan migrate and friends, and what is still pending. */
class MigrationController extends Controller
{
    /** Commands that drop tables or undo migrations. */
    public const DESTRUCTIVE = ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback'];

    public function __invoke(Request $request): View
    {
        $period = Period::fromRequest($request);
        $runs = fn () => Db::table('migration_runs')->where('occurred_at', '>=', $period->since);
        $slow = (int) config('laracheck.migrations.slow_ms', 10000);

        $page = $runs()->orderByDesc('occurred_at')->paginate(20)->withQueryString();
        $steps = Db::table('migration_steps')->whereIn('run_id', $page->pluck('id')->all())->orderBy('id')->get()->groupBy('run_id');

        return view('laracheck::migrations', [
            'period' => $period,
            'status' => MigrationStatus::read(),
            'slowMs' => $slow,
            'last' => Db::table('migration_runs')->where('status', '!=', 'nothing')->orderByDesc('occurred_at')->first(),
            'stats' => [
                'runs' => $runs()->count(),
                'failed' => $runs()->whereIn('status', ['failed', 'interrupted'])->count(),
                'destructive' => $runs()->where(fn ($q) => $q->whereIn('command', self::DESTRUCTIVE)->orWhere('method', 'down'))->count(),
                'migrations' => (int) $runs()->sum('migrations_count'),
            ],
            'runs' => $page,
            'steps' => $steps,
            'slowest' => Db::table('migration_steps')->where('occurred_at', '>=', $period->since)->whereNotNull('duration_ms')
                ->orderByDesc('duration_ms')->limit(10)->get(),
        ]);
    }
}
