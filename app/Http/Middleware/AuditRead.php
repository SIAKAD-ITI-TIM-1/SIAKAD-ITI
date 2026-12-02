<?php

namespace App\Http\Middleware;

use App\Services\AuditService;
use App\Support\AuditAction;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records one audit row for every signed-in read (FR-014, T-90).
 *
 * Changes are recorded by the controller that made them, because only the controller
 * knows which record moved and why. Reads need no such knowledge: the path already
 * names the entity, so one middleware covers every read endpoint today and every read
 * endpoint added later, without anyone remembering to call anything.
 *
 * Three kinds of request are left alone on purpose:
 *
 * - writes, because their controller writes a precise action and a second row here
 *   would double count every change;
 * - requests that failed, because nothing was read — the request log already keeps
 *   the 401/403/404 line with its status;
 * - `/up` and `/version`, which are probes and carry no record.
 */
class AuditRead
{
    public function __construct(private readonly AuditService $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') || $request->user() === null) {
            return $response;
        }

        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        $action = AuditAction::readFor($request->path());

        if ($action === null) {
            return $response;
        }

        $this->audit->viewed($request, $action, $this->recordId($request));

        return $response;
    }

    /**
     * The id sitting in the path, so reading one student can be told apart from reading
     * the list. Anything that is not shaped like our prefixed ids is not an id.
     */
    private function recordId(Request $request): ?string
    {
        $candidate = explode('/', $request->path())[3] ?? '';

        return preg_match('/^[a-z]{2,4}_[A-Za-z0-9]+/', $candidate) === 1 ? $candidate : null;
    }
}
