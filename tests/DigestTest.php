<?php

namespace Phpguard\Laracheck\Tests;

use Illuminate\Support\Facades\Mail;
use Phpguard\Laracheck\Mail\DigestMail;
use Phpguard\Laracheck\Tests\Support\Payloads;

class DigestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function seedTwoWeeks(): void
    {
        $lastWeek = ['timestamp' => now()->subDays(9)->getTimestamp()];
        $this->store([
            Payloads::request(['duration_ms' => 100] + $lastWeek), Payloads::request(['duration_ms' => 100] + $lastWeek),
            Payloads::exception($lastWeek),
        ]);
        $this->store([
            Payloads::request(['duration_ms' => 300]), Payloads::request(['duration_ms' => 300, 'status' => 500]),
            Payloads::exception(), Payloads::exception(),
            Payloads::exception(['exception' => ['class' => 'App\\Exceptions\\PaymentDeclined', 'message' => 'Card declined']]),
            Payloads::job(['status' => 'failed']),
        ]);
    }

    public function test_the_digest_compares_this_week_with_the_previous_one(): void
    {
        $this->seedTwoWeeks();

        $this->artisan('laracheck:digest --to=team@example.com')->assertSuccessful();

        Mail::assertSent(DigestMail::class, function (DigestMail $mail) {
            $html = $mail->render();

            return $mail->hasTo('team@example.com')
                && str_contains($html, 'PaymentDeclined')   // new this week
                && str_contains($html, '+200%')             // 3 errors vs 1
                && str_contains($html, '300 ms')            // p95 this week
                && str_contains($html, route('laracheck.overview'));
        });
    }

    public function test_recipients_come_from_config_and_the_digest_is_scheduled_weekly(): void
    {
        config(['laracheck.digest.emails' => ['lead@example.com', 'cto@example.com']]);

        $this->artisan('laracheck:digest')->assertSuccessful();
        Mail::assertSent(DigestMail::class, fn (DigestMail $m) => $m->hasTo('lead@example.com') && $m->hasTo('cto@example.com'));

        $this->artisan('schedule:list')->expectsOutputToContain('laracheck:digest');
    }

    public function test_without_recipients_nothing_is_sent(): void
    {
        $this->artisan('laracheck:digest')->assertFailed();
        Mail::assertNothingSent();
    }

    public function test_settings_can_send_the_digest_now(): void
    {
        config(['laracheck.digest.emails' => ['lead@example.com']]);

        $this->actingAs($this->admin())->get('/laracheck/settings')->assertOk()->assertSee('lead@example.com');
        $this->actingAs($this->admin())->post('/laracheck/digest/send')->assertRedirect();

        Mail::assertSent(DigestMail::class, fn (DigestMail $m) => $m->hasTo('lead@example.com'));
    }
}
