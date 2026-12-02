<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * One line per request in the `requests` log channel (T-90).
 *
 * The line is JSON so a person can read it and `jq` can filter it. Three fields are
 * deliberately missing, and none of them may be added later without a decision:
 *
 * - the query string — it carries filters that can name a student
 * - headers — the Authorization header holds the bearer token
 * - the user id — a log line is not a place to copy personal data (SEC-007)
 *
 * A 5xx answer is written at `error` level, so `grep '"level":"error"'` on the container
 * log is the way to see failures without reading every request.
 */
class RequestLogService
{
    public function record(Request $request, Response $response, float $durationMs): void
    {
        $status = $response->getStatusCode();

        Log::channel('requests')->log(
            $status >= 500 ? 'error' : 'info',
            'request',
            [
                'method' => $request->getMethod(),
                'path' => '/'.ltrim($request->path(), '/'),
                'status' => $status,
                'durationMs' => round($durationMs, 1),
            ],
        );
    }
}
