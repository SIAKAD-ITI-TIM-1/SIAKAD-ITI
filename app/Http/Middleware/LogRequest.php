<?php

namespace App\Http\Middleware;

use App\Services\RequestLogService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Times the request and hands it to RequestLogService. All the rules about what may be
 * written live in the service; this class only measures.
 */
class LogRequest
{
    public function __construct(private readonly RequestLogService $requests) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        $response = $next($request);

        $this->requests->record($request, $response, (microtime(true) - $startedAt) * 1000);

        return $response;
    }
}
