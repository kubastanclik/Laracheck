<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Str;
use Phpguard\Laracheck\Browser\SourceMaps;
use Phpguard\Laracheck\Models\Issue;

class SourceMapTest extends TestCase
{
    private const BUNDLE = __DIR__.'/fixtures/sourcemaps/public/build/assets/app-4f1a2b.js';

    protected function setUp(): void
    {
        parent::setUp();
        config(['laracheck.browser.sourcemaps_path' => __DIR__.'/fixtures/sourcemaps/public']);
    }

    /** Where ".total" is in the minified bundle, the way a browser stack trace reports it (1-based). */
    private function minifiedFrame(): array
    {
        $code = file_get_contents(self::BUNDLE);
        $offset = strpos($code, '.summary.total');

        return ['function' => 'o', 'file' => 'https://shop.test/build/assets/app-4f1a2b.js', 'line' => 1, 'column' => $offset + 1];
    }

    public function test_a_minified_frame_is_mapped_to_the_original_source(): void
    {
        $frame = app(SourceMaps::class)->resolve([$this->minifiedFrame()])[0];

        $this->assertStringEndsWith('resources/js/cart.js', $frame['file']);
        $this->assertSame(5, $frame['line']);
        $this->assertSame('renderCart', $frame['function']);
        $this->assertSame('js', $frame['lang']);
        $this->assertTrue($frame['in_app']);
        $this->assertStringContainsString('cart.summary.total', $frame['context'][5]);
        $this->assertSame('https://shop.test/build/assets/app-4f1a2b.js:1:'.$this->minifiedFrame()['column'], $frame['minified']);
    }

    public function test_frames_without_a_map_and_paths_outside_public_are_left_alone(): void
    {
        $frames = [
            ['function' => 'x', 'file' => 'https://shop.test/build/assets/missing.js', 'line' => 1, 'column' => 5],
            ['function' => 'y', 'file' => 'https://shop.test/../../../../etc/passwd', 'line' => 1, 'column' => 1],
            ['function' => 'z', 'file' => 'https://cdn.other.test/lib.js', 'line' => 1, 'column' => 1],
        ];

        $this->assertSame($frames, app(SourceMaps::class)->resolve($frames, 'shop.test'));
    }

    public function test_source_maps_can_be_turned_off(): void
    {
        config(['laracheck.browser.sourcemaps' => false]);

        $this->assertSame([$this->minifiedFrame()], app(SourceMaps::class)->resolve([$this->minifiedFrame()]));
    }

    public function test_ingested_javascript_errors_show_the_original_code(): void
    {
        $session = (string) Str::uuid();
        $this->postJson('/laracheck/ingest', [
            'session' => ['id' => $session, 'url' => 'https://shop.test/cart'],
            'events' => [[
                'type' => 'error', 'name' => 'TypeError', 'message' => "Cannot read properties of undefined (reading 'total')",
                'frames' => [$this->minifiedFrame()], 'url' => 'https://shop.test/cart', 'timestamp' => (int) (microtime(true) * 1000),
            ]],
        ])->assertNoContent();

        $issue = Issue::sole();
        $this->assertStringEndsWith('resources/js/cart.js', $issue->file);
        $this->assertSame(5, $issue->line);

        $this->actingAs($this->admin())->get('/laracheck/issues/'.$issue->id)
            ->assertOk()
            ->assertSee('renderCart')
            ->assertSee('summary', false)
            ->assertSee('app-4f1a2b.js:1:', false);
    }
}
