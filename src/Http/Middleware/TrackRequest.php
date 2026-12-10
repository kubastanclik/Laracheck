<?php

namespace Phpguard\Laracheck\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Phpguard\Laracheck\Recorder;

/** Global middleware: marks the start of a request so exceptions get request context. */
class TrackRequest
{
    public function __construct(private Recorder $recorder) {}

    public function handle(Request $request, Closure $next)
    {
        $this->recorder->beginRequest($request);

        return $next($request);
    }
}
