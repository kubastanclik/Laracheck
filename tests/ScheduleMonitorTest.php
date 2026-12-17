<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Phpguard\Laracheck\Mail\AlertMail;
use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Tests\Support\Payloads;

class ScheduleMonitorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(now()->startOfHour()->addMinutes(2)); // 10:02
        app(Schedule::class)->command('reports:daily')->everyFiveMinutes();
        app(Schedule::class)->command('backup:run')->hourly()->environments('production');
    }

    private function missed(): array
    {
        return Db::table('scheduled_task_events')->where('status', 'missed')->pluck('task')->all();
    }

    public function test_a_task_that_did_not_run_when_due_is_recorded_as_missed_once(): void
    {
        $this->artisan('laracheck:alerts')->assertSuccessful(); // 10:02, watching starts here
        $this->assertSame([], $this->missed());

        $this->travel(5)->minutes(); // 10:07: the 10:05 run never happened
        $this->artisan('laracheck:alerts');
        $this->artisan('laracheck:alerts');

        $this->assertSame(['php artisan reports:daily'], $this->missed());
    }

    public function test_a_run_that_started_or_finished_is_not_missed(): void
    {
        $this->artisan('laracheck:alerts');
        $this->travel(5)->minutes();
        $this->store([Payloads::scheduledTask(['task' => 'php artisan reports:daily', 'timestamp' => now()->subMinutes(2)->getTimestamp()])]);

        $this->artisan('laracheck:alerts');

        $this->assertSame([], $this->missed());
    }

    public function test_a_long_task_that_is_still_running_is_not_missed(): void
    {
        $this->artisan('laracheck:alerts');
        $this->travel(3)->minutes(); // 10:05, the task starts
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'reports:daily'));
        event(new \Illuminate\Console\Events\ScheduledTaskStarting($event));
        $this->travel(2)->minutes();

        $this->artisan('laracheck:alerts');

        $this->assertSame([], $this->missed());
    }

    public function test_the_scheduler_page_shows_the_schedule_and_missed_runs(): void
    {
        $this->artisan('laracheck:alerts');
        $this->travel(5)->minutes();
        $this->artisan('laracheck:alerts');

        $this->actingAs($this->admin())->get('/laracheck/scheduled')
            ->assertOk()
            ->assertSee('*/5 * * * *')
            ->assertSee('Missed')
            ->assertDontSee('backup:run'); // only in production
    }

    public function test_missed_runs_rule(): void
    {
        AlertRule::create(['name' => 'cron', 'type' => 'missed_scheduled_tasks', 'threshold' => 1, 'window_minutes' => 60,
            'channels' => [['type' => 'email', 'target' => 'ops@example.com']]]);

        $this->artisan('laracheck:alerts');
        $this->travel(5)->minutes();
        $this->artisan('laracheck:alerts');

        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => str_contains($m->body, '1'));
    }

    public function test_the_dashboard_warns_when_the_scheduler_stopped(): void
    {
        $this->actingAs($this->admin())->get('/laracheck/scheduled')->assertOk()->assertSee('has not run yet');

        $this->artisan('laracheck:alerts');
        $this->actingAs($this->admin())->get('/laracheck/scheduled')->assertOk()->assertDontSee('data-scheduler-down', false);

        $this->travel(10)->minutes();
        $this->actingAs($this->admin())->get('/laracheck/scheduled')->assertOk()->assertSee('data-scheduler-down', false);
    }

    public function test_app_traffic_raises_the_scheduler_down_alert(): void
    {
        AlertRule::create(['name' => 'cron down', 'type' => 'scheduler_down', 'channels' => [['type' => 'email', 'target' => 'ops@example.com']]]);
        Route::get('/shop', fn () => 'ok');

        $this->artisan('laracheck:alerts');
        $this->get('/shop');
        Mail::assertNothingSent();

        $this->travel(10)->minutes();
        Cache::forget('laracheck:heartbeat-check');
        $this->get('/shop');
        $this->get('/shop');

        Mail::assertSent(AlertMail::class, 1);
    }
}
