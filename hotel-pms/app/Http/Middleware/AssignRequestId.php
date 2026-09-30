<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request a server-generated UUID. It is added to every log line (Context), stored on
 * activity log entries, passed into queued jobs and returned as X-Request-Id. An incoming
 * X-Request-Id (e.g. from a proxy) is kept only as log context, never trusted as our id.
 */
class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid();

        Context::add('request_id', $requestId);

        if ($upstream = $request->headers->get('X-Request-Id')) {
            Context::add('upstream_request_id', Str::limit($upstream, 100, ''));
        }

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
