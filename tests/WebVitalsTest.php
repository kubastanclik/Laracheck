<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Phpguard\Laracheck\Mail\AlertMail;
use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Support\Db;

class WebVitalsTest extends TestCase
{
    private function send(array $vitals, string $url = 'https://shop.test/products/1842', string $ua = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/131.0 Safari/537.36'): void
    {
        $this->withHeader('User-Agent', $ua)->postJson('/laracheck/ingest', [
            'session' => ['id' => (string) Str::uuid(), 'url' => $url],
            'events' => [['type' => 'vitals', 'url' => $url, 'timestamp' => (int) (microtime(true) * 1000)] + $vitals],
        ])->assertNoContent();
    }

    public function test_vitals_are_stored_per_page_with_ids_collapsed(): void
    {
        $this->send(['lcp' => 2100.5, 'inp' => 120, 'cls' => 0.04, 'fcp' => 900, 'ttfb' => 200, 'bogus' => 1]);

        $row = Db::table('web_vitals')->sole();
        $this->assertSame('/products/{id}', $row->path);
        $this->assertSame('desktop', $row->device);
        $this->assertEquals(2100.5, $row->lcp);
        $this->assertEquals(0.04, $row->cls);
    }

    public function test_impossible_values_are_dropped(): void
    {
        $this->send(['lcp' => -5, 'cls' => 50, 'inp' => 'fast']);

        $row = Db::table('web_vitals')->first();
        $this->assertTrue($row === null || ($row->lcp === null && $row->cls === null && $row->inp === null));
    }

    public function test_the_vitals_page_shows_p75_per_page_with_a_rating(): void
    {
        foreach ([1800, 2000, 2200, 4800] as $lcp) {
            $this->send(['lcp' => $lcp, 'inp' => 90, 'cls' => 0.02]);
        }
        $this->send(['lcp' => 1200, 'inp' => 600, 'cls' => 0.3], 'https://shop.test/checkout', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148 Safari/604.1');

        $this->actingAs($this->admin())->get('/laracheck/vitals')
            ->assertOk()
            ->assertSee('/products/{id}')
            ->assertSee('/checkout')
            ->assertSee('Poor');

        $this->actingAs($this->admin())->get('/laracheck/vitals?device=mobile')
            ->assertOk()->assertSee('/checkout')->assertDontSee('/products/{id}');
    }

    public function test_web_vitals_alert_on_the_p75_of_a_metric(): void
    {
        Mail::fake();
        AlertRule::create(['name' => 'LCP', 'type' => 'web_vitals', 'threshold' => 2500, 'filters' => ['metric' => 'lcp', 'route' => 'products'],
            'channels' => [['type' => 'email', 'target' => 'ops@example.com']]]);

        foreach ([1000, 1100, 1200] as $lcp) {
            $this->send(['lcp' => $lcp]);
        }
        $this->send(['lcp' => 9000], 'https://shop.test/about');
        $this->artisan('laracheck:alerts');
        Mail::assertNothingSent();

        foreach ([3000, 3500, 4000, 4200, 4400] as $lcp) {
            $this->send(['lcp' => $lcp]);
        }
        $this->artisan('laracheck:alerts');
        Mail::assertSent(AlertMail::class, fn (AlertMail $m) => str_contains($m->body, 'LCP'));
    }
}
