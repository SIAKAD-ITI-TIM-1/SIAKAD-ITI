<?php

use App\Http\Controllers\VersionController;
use App\Http\Middleware\AuditRead;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\LogRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Outside the web group: the probe carries no session and touches no database,
            // so it still answers when either of them is the thing that broke.
            Route::get('/version', VersionController::class);
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // There is no web sign-in page, so a guest must never be redirected: without
        // this the auth middleware calls route('login'), which does not exist, and any
        // request that does not ask for JSON answers 500 instead of the contract 401.
        // Point this at the Blade sign-in route once that page exists.
        $middleware->redirectGuestsTo(null);

        // `->middleware('role:ADMIN_ACADEMIC')` on a route; the names are the seven
        // contract roles and the middleware answers the 403 envelope itself.
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);

        // One structured line per request, written by RequestLogService (T-90).
        // Appended globally so a request that never reaches a route is still counted.
        $middleware->append(LogRequest::class);

        // Every signed-in read leaves one audit row (FR-014, T-90). The path names the
        // entity, so one middleware covers the read endpoints that exist and the ones
        // added later; a write is recorded by its controller with a precise action.
        $middleware->api(append: [AuditRead::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The three failures the contract gives a body of their own. Without these
        // the framework answers with its own shape and the envelope is broken.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $details = collect($e->errors())
                ->flatMap(fn (array $messages, string $field) => array_map(
                    fn (string $message) => ['field' => $field, 'message' => $message],
                    $messages,
                ))
                ->values()
                ->all();

            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', $details);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return $request->is('api/*')
                ? ApiResponse::error('UNAUTHORIZED_TOKEN', 401, 'Token tidak ada, kedaluwarsa, atau sudah dicabut')
                : null;
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            return $request->is('api/*')
                ? ApiResponse::error('RATE_LIMITED', 429, 'Permintaan melebihi batas')
                : null;
        });
    })->create();
