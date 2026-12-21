<?php

namespace Phpguard\Laracheck\Browser;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Phpguard\Laracheck\Http\Controllers\BrowserController;
use Phpguard\Laracheck\Recorder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Adds the browser SDK to the app's HTML pages, with the trace id of the request that rendered the page
 * (that is how a page view, its JavaScript errors and its replay find the server request behind them).
 */
class Injector
{
    public function __construct(private Recorder $recorder) {}

    public function enabled(): bool
    {
        return $this->recorder->enabled() && (bool) config('laracheck.browser.enabled', true);
    }

    /** The <script> tag (empty when the SDK is off). Also what @laracheckBrowser prints. */
    public function tag(): string
    {
        if (! $this->enabled()) {
            return '';
        }

        try {
            $replay = (array) config('laracheck.browser.replay', []);
            $errorsOnly = ReplayPolicy::keepsOnlyErrors();
            $attributes = [
                'src' => BrowserController::url('browser.js'),
                'async' => true,
                'data-laracheck-sdk' => true,
                'data-endpoint' => route('laracheck.ingest'),
                'data-recorder' => BrowserController::url('recorder.js'),
                'data-trace' => $this->recorder->traceId(),
                // "errors only": every session records (frequent snapshots); the server keeps what matters
                'data-replay-sessions' => $errorsOnly ? '1' : self::rate($replay['session_sample_rate'] ?? 0.1),
                'data-replay-errors' => $errorsOnly ? '0' : self::rate($replay['error_sample_rate'] ?? 1.0),
                'data-replay-checkout' => $errorsOnly ? (string) ReplayPolicy::checkoutMs() : null,
                'data-mask-inputs' => ($replay['mask_all_inputs'] ?? true) ? '1' : '0',
                'data-mask-text' => ($replay['mask_all_text'] ?? false) ? '1' : '0',
                'data-release' => config('laracheck.release'),
                'data-websockets' => config('laracheck.websockets.enabled', true) ? '1' : '0',
                'nonce' => self::nonce(),
            ];
        } catch (Throwable) {
            return '';
        }

        $html = '<script';
        foreach ($attributes as $name => $value) {
            if ($value === true) {
                $html .= ' '.$name;
            } elseif ($value !== null && $value !== false && $value !== '') {
                $html .= ' '.$name.'="'.e((string) $value).'"';
            }
        }

        return $html.'></script>';
    }

    /** Put the tag right after <head> of full HTML pages; anything else is left untouched. */
    public function inject(Request $request, Response $response): void
    {
        if (! $this->enabled() || ! config('laracheck.browser.inject', true) || $this->recorder->shouldIgnoreRequest($request)) {
            return;
        }

        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse || $response->isRedirection()) {
            return;
        }

        $type = (string) $response->headers->get('Content-Type');
        if ($type !== '' && ! str_contains(strtolower($type), 'text/html')) {
            return;
        }

        $content = $response->getContent();
        if (! is_string($content) || str_contains($content, 'data-laracheck-sdk')
            || ! preg_match('/<head(\s[^>]*)?>/i', $content, $match, PREG_OFFSET_CAPTURE)) {
            return;
        }

        $at = $match[0][1] + strlen($match[0][0]);
        // after <meta charset> when it is there: the charset must stay within the page's first 1024 bytes
        if (preg_match('/<meta\s+charset\s*=[^>]*>/i', $content, $charset, PREG_OFFSET_CAPTURE, $at) && $charset[0][1] - $at < 512) {
            $at = $charset[0][1] + strlen($charset[0][0]);
        }
        $response->setContent(substr($content, 0, $at).$this->tag().substr($content, $at));

        if ($response->headers->has('Content-Length')) {
            $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));
        }
    }

    /** Apps with a Content-Security-Policy nonce (Vite::useCspNonce()) get it on our tag too. */
    private static function nonce(): ?string
    {
        try {
            return Vite::cspNonce();
        } catch (Throwable) {
            return null;
        }
    }

    private static function rate(mixed $value): string
    {
        return (string) max(0.0, min(1.0, (float) $value));
    }
}
