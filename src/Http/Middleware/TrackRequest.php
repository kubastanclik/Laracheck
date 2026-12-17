<?php

namespace Phpguard\Laracheck\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Phpguard\Laracheck\Browser\Injector;
use Phpguard\Laracheck\Recorder;
use Phpguard\Laracheck\Scheduling\ScheduleMonitor;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Global middleware: marks the start of a request so exceptions get request context, and on the way
 * out adds the browser SDK to HTML pages and tells the SDK which trace answered its fetch/XHR.
 */
class TrackRequest
{
    public function __construct(private Recorder $recorder, private Injector $injector) {}

    public function handle(Request $request, Closure $next)
    {
        $this->recorder->beginRequest($request);

        $response = $next($request);

        if ($response instanceof Response) {
            try {
                if ($this->recorder->sessionId() !== null && ! $this->recorder->shouldIgnoreRequest($request)) {
                    $response->headers->set('X-Laracheck-Trace', $this->recorder->traceId());
                }
                $this->injector->inject($request, $response);
            } catch (Throwable) {
                // never let monitoring break the application
            }
        }

        return $response;
    }

    /** After the response was sent: notice a dead scheduler (throttled to once every 5 minutes). */
    public function terminate(Request $request, $response): void
    {
        if ($this->recorder->enabled()) {
            app(ScheduleMonitor::class)->checkFromTraffic();
        }
    }
}
