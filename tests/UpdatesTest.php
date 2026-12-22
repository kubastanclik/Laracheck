<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Updates\UpdateChecker;

class UpdatesTest extends TestCase
{
    private const PACKAGIST = 'https://repo.packagist.org/p2/kubastanclik/laracheck.json';

    private const GITHUB = 'https://api.github.com/repos/kubastanclik/Laracheck/releases*';

    protected function setUp(): void
    {
        parent::setUp();
        $this->installed('1.0.0');
    }

    private function installed(string $version): void
    {
        $this->app->instance(UpdateChecker::class, new UpdateChecker($version));
    }

    private function fakeReleases(bool $onPackagist = true): void
    {
        Http::fake([
            self::PACKAGIST => $onPackagist
                ? Http::response(['packages' => ['kubastanclik/laracheck' => [
                    ['version' => 'v1.3.0-beta.1'], ['version' => 'v1.2.0'], ['version' => 'v1.1.0'], ['version' => 'v1.0.0'],
                ]]])
                : Http::response('', 404),
            self::GITHUB => Http::response([
                ['tag_name' => 'v1.2.0', 'name' => 'v1.2.0', 'body' => "### Security\n- Escape breadcrumbs", 'html_url' => 'https://github.com/kubastanclik/Laracheck/releases/tag/v1.2.0',
                    'published_at' => '2026-12-10T10:00:00Z', 'draft' => false, 'prerelease' => false],
                ['tag_name' => 'v1.1.0', 'name' => 'v1.1.0', 'body' => "- Session replay", 'html_url' => 'https://github.com/kubastanclik/Laracheck/releases/tag/v1.1.0',
                    'published_at' => '2026-12-01T10:00:00Z', 'draft' => false, 'prerelease' => false],
                ['tag_name' => 'v1.0.0', 'name' => 'v1.0.0', 'body' => 'First release', 'html_url' => 'https://github.com/kubastanclik/Laracheck/releases/tag/v1.0.0',
                    'published_at' => '2026-11-20T10:00:00Z', 'draft' => false, 'prerelease' => false],
            ]),
        ]);
    }

    public function test_the_latest_stable_version_comes_from_packagist_with_notes_from_github(): void
    {
        $this->fakeReleases();

        $status = app(UpdateChecker::class)->status(refresh: true);

        $this->assertSame('1.2.0', $status['latest']);
        $this->assertTrue($status['outdated']);
        $this->assertTrue($status['security']);
        $this->assertSame(['1.2.0', '1.1.0'], array_column($status['newer'], 'version'));
        $this->assertStringContainsString('Escape breadcrumbs', $status['newer'][0]['notes']);
    }

    public function test_github_releases_are_used_when_the_package_is_not_on_packagist(): void
    {
        $this->fakeReleases(onPackagist: false);

        $this->assertSame('1.2.0', app(UpdateChecker::class)->status(refresh: true)['latest']);
    }

    public function test_the_result_is_cached_and_never_fetched_while_rendering_pages(): void
    {
        $this->fakeReleases();

        $this->assertNull(app(UpdateChecker::class)->cached());
        app(UpdateChecker::class)->status(refresh: true);
        app(UpdateChecker::class)->status();
        app(UpdateChecker::class)->cached();

        Http::assertSentCount(2);
    }

    public function test_checking_can_be_turned_off(): void
    {
        config(['laracheck.updates.check' => false]);
        Http::fake();

        $this->assertNull(app(UpdateChecker::class)->status(refresh: true));
        Http::assertNothingSent();
    }

    public function test_a_failed_check_does_not_break_anything(): void
    {
        Http::fake(['*' => Http::response('', 500)]);

        $this->assertNull(app(UpdateChecker::class)->status(refresh: true)['latest'] ?? null);
    }

    public function test_the_dashboard_announces_a_newer_version(): void
    {
        $this->fakeReleases();
        app(UpdateChecker::class)->status(refresh: true);

        $this->actingAs($this->admin())->get('/laracheck')
            ->assertOk()
            ->assertSee('data-update-banner', false)
            ->assertSee('1.2.0')
            ->assertSee('php artisan laracheck:update');
    }

    public function test_no_banner_when_up_to_date_or_never_checked(): void
    {
        $this->actingAs($this->admin())->get('/laracheck')->assertOk()->assertDontSee('data-update-banner', false);

        $this->installed('1.2.0');
        $this->fakeReleases();
        app(UpdateChecker::class)->status(refresh: true);

        $this->actingAs($this->admin())->get('/laracheck')->assertOk()->assertDontSee('data-update-banner', false);
    }

    public function test_settings_list_the_release_notes_and_can_check_again(): void
    {
        $this->fakeReleases();

        $this->actingAs($this->admin())->post('/laracheck/updates/check')->assertRedirect();

        $this->actingAs($this->admin())->get('/laracheck/settings')
            ->assertOk()
            ->assertSee('1.0.0')
            ->assertSee('Escape breadcrumbs')
            ->assertSee('Session replay')
            ->assertDontSee('First release');
    }

    public function test_the_update_command_updates_migrates_and_verifies(): void
    {
        Process::fake();
        $this->fakeReleases();

        $this->artisan('laracheck:update --force')->assertSuccessful();

        Process::assertRanTimes(fn ($process) => str_contains(implode(' ', (array) $process->command), 'composer') && str_contains(implode(' ', (array) $process->command), 'update kubastanclik/laracheck'), 1);
        Process::assertRan(fn ($process) => str_contains(implode(' ', (array) $process->command), 'laracheck:install'));
        Process::assertRan(fn ($process) => str_contains(implode(' ', (array) $process->command), 'view:clear'));
        Process::assertRan(fn ($process) => str_contains(implode(' ', (array) $process->command), 'laracheck:test'));
    }

    public function test_the_update_command_stops_when_composer_fails(): void
    {
        Process::fake(['*composer*' => Process::result(errorOutput: 'Your requirements could not be resolved', exitCode: 2)]);
        $this->fakeReleases();

        $this->artisan('laracheck:update --force')->assertFailed();

        Process::assertNotRan(fn ($process) => str_contains(implode(' ', (array) $process->command), 'laracheck:install'));
    }

    public function test_a_pending_laracheck_migration_makes_the_dashboard_ask_for_the_update(): void
    {
        $this->assertSame([], Db::pendingMigrations());

        \Illuminate\Support\Facades\DB::table('migrations')->where('migration', 'like', '%add_filters_to_laracheck_alert_rules%')->delete();

        $this->assertSame(['2026_12_17_000000_add_filters_to_laracheck_alert_rules'], Db::pendingMigrations());
        $this->actingAs($this->admin())->get('/laracheck')->assertOk()->assertSee('Create tables');
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }
}
