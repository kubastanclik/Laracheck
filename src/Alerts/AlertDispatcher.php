<?php

namespace Phpguard\Laracheck\Alerts;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Phpguard\Laracheck\Mail\AlertMail;
use Phpguard\Laracheck\Models\AlertRule;
use Throwable;

class AlertDispatcher
{
    public function send(AlertRule $rule, string $subject, string $body, ?string $url = null): void
    {
        $rule->forceFill(['last_triggered_at' => now()])->save();
        $rule->notifications()->create(['subject' => $subject, 'body' => $body, 'url' => $url]);

        $text = "*{$subject}*\n{$body}".($url ? "\n{$url}" : '');

        foreach ($rule->channels ?? [] as $channel) {
            $target = $channel['target'] ?? null;
            if (! $target) {
                continue;
            }

            try {
                match ($channel['type'] ?? null) {
                    'email' => Mail::to($target)->send(new AlertMail($subject, $body, $url)),
                    'slack' => Http::timeout(5)->post($target, ['text' => $text])->throw(),
                    'discord' => Http::timeout(5)->post($target, ['content' => str_replace('*', '**', $text)])->throw(),
                    'webhook' => Http::timeout(5)->post($target, [
                        'subject' => $subject,
                        'body' => $body,
                        'url' => $url,
                        'app' => config('app.name'),
                        'environment' => config('laracheck.environment'),
                        'rule' => ['id' => $rule->id, 'name' => $rule->name, 'type' => $rule->type],
                        'triggered_at' => now()->toIso8601String(),
                    ])->throw(),
                    default => null,
                };
            } catch (Throwable $e) {
                Log::warning('laracheck alert delivery failed', [
                    'rule' => $rule->id, 'channel' => $channel['type'] ?? null, 'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
