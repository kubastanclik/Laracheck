<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Support\Db;

class ReplayStorageTest extends TestCase
{
    private string $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = (string) Str::uuid();
    }

    public function test_chunks_are_stored_in_the_database_by_default(): void
    {
        $this->record(0, 1000);

        $chunk = Db::table('browser_replay_chunks')->first();
        $this->assertNull($chunk->disk);
        $this->assertNotSame('', $chunk->payload);
        $this->assertSame(strlen($chunk->payload), (int) $chunk->stored_bytes);
    }

    public function test_chunks_go_to_a_disk_as_gzipped_files_and_play_back(): void
    {
        Storage::fake('replays');
        config(['laracheck.browser.replay.storage' => 'replays']);

        $this->record(1, 2000);
        $this->record(0, 1000);

        $chunks = Db::table('browser_replay_chunks')->orderBy('seq')->get();
        $this->assertSame(['replays', 'replays'], $chunks->pluck('disk')->all());
        $this->assertSame(['', ''], $chunks->pluck('payload')->all());
        foreach ($chunks as $chunk) {
            $this->assertStringStartsWith('laracheck/replays/'.$this->session.'/', $chunk->path);
            Storage::disk('replays')->assertExists($chunk->path);
            $this->assertSame(strlen(Storage::disk('replays')->get($chunk->path)), (int) $chunk->stored_bytes);
        }

        $this->assertSame([1000, 2000], $this->played());
    }

    public function test_recordings_made_before_the_storage_changed_still_play_back(): void
    {
        Storage::fake('replays');
        $this->record(0, 1000);
        config(['laracheck.browser.replay.storage' => 'replays']);
        $this->record(1, 2000);

        $this->assertSame([null, 'replays'], Db::table('browser_replay_chunks')->orderBy('seq')->pluck('disk')->all());
        $this->assertSame([1000, 2000], $this->played());
    }

    public function test_a_missing_file_is_skipped_on_playback(): void
    {
        Storage::fake('replays');
        config(['laracheck.browser.replay.storage' => 'replays']);
        $this->record(0, 1000);
        $this->record(1, 2000);
        Storage::disk('replays')->delete(Db::table('browser_replay_chunks')->where('seq', 0)->value('path'));

        $this->assertSame([2000], $this->played());
    }

    public function test_settings_show_the_space_used_per_storage(): void
    {
        Storage::fake('replays');
        $this->record(0, 1000);
        config(['laracheck.browser.replay.storage' => 'replays']);
        $this->record(1, 2000);

        $this->actingAs($this->admin())->get('/laracheck/settings')->assertOk()
            ->assertSee('Session replays')
            ->assertSee('Database (testing)')
            ->assertSee('Disk replays')
            ->assertSee('1 chunk')
            ->assertSee('Prune recordings');
    }

    public function test_settings_warn_about_a_disk_that_is_not_configured(): void
    {
        config(['laracheck.browser.replay.storage' => 'nope']);

        $this->actingAs($this->admin())->get('/laracheck/settings')->assertOk()
            ->assertSee('The disk nope is not in config/filesystems.php');
    }

    public function test_the_prune_button_deletes_old_recordings_with_their_files_and_keeps_the_sessions(): void
    {
        Storage::fake('replays');
        config(['laracheck.browser.replay.storage' => 'replays']);
        $this->record(0, 1000);
        $old = Db::table('browser_replay_chunks')->value('path');
        Db::table('browser_replay_chunks')->update(['occurred_at' => now()->subDays(10)]);
        $this->record(1, 2000);

        $this->actingAs($this->admin())->post('/laracheck/replays/prune', ['days' => 7])
            ->assertRedirect('/laracheck/settings#replays')->assertSessionHas('status');

        Storage::disk('replays')->assertMissing($old);
        $this->assertSame([1], Db::table('browser_replay_chunks')->pluck('seq')->all());
        $this->assertTrue((bool) Db::table('browser_sessions')->value('has_replay'));
    }

    public function test_pruning_everything_empties_the_database_and_the_disk(): void
    {
        Storage::fake('replays');
        $this->record(0, 1000);
        config(['laracheck.browser.replay.storage' => 'replays']);
        $this->record(1, 2000);

        $this->actingAs($this->admin())->post('/laracheck/replays/prune', ['days' => 0])->assertRedirect();

        $this->assertSame(0, Db::table('browser_replay_chunks')->count());
        $this->assertSame([], Storage::disk('replays')->allFiles());
        $this->assertSame([], Storage::disk('replays')->allDirectories('laracheck/replays'));
        $session = Db::table('browser_sessions')->first();
        $this->assertFalse((bool) $session->has_replay);
        $this->assertSame(0, (int) $session->replay_bytes);
    }

    public function test_the_prune_command_deletes_the_files_too(): void
    {
        Storage::fake('replays');
        config(['laracheck.browser.replay.storage' => 'replays']);
        $this->record(0, 1000);
        Db::table('browser_replay_chunks')->update(['occurred_at' => now()->subDays(30)]);

        $this->artisan('laracheck:prune')->assertSuccessful();

        $this->assertSame(0, Db::table('browser_replay_chunks')->count());
        $this->assertSame([], Storage::disk('replays')->allFiles());
    }

    public function test_the_prune_days_are_validated(): void
    {
        $this->actingAs($this->admin())->post('/laracheck/replays/prune', ['days' => -1])->assertSessionHasErrors('days');
    }

    private function record(int $seq, int $timestamp): void
    {
        $this->postJson('/laracheck/ingest', [
            'session' => ['id' => $this->session, 'url' => 'https://shop.test/cart', 'screen' => '1280x800', 'replay' => 'session'],
            'events' => [['type' => 'replay', 'seq' => $seq, 'events' => [['type' => 3, 'data' => ['source' => 1], 'timestamp' => $timestamp]]]],
        ])->assertNoContent();
    }

    /** @return list<int> timestamps of the events the player gets */
    private function played(): array
    {
        $response = $this->actingAs($this->admin())->get('/laracheck/sessions/'.$this->session.'/replay')->assertOk();

        return array_column(json_decode($response->streamedContent(), true), 'timestamp');
    }
}
