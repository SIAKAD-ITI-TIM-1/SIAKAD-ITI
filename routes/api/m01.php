<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\StudentController;
use Illuminate\Support\Facades\Route;

/*
 * M01 — authentication and users. Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php; they must match docs/openapi.yaml exactly.
 *
 * Sign-in is public on purpose and carries the `login` limiter (per client and per
 * identifier, defined in AppServiceProvider). Change-password repeats a credential,
 * so it gets a plain per-client limit; without one a stolen token could be used to
 * guess the old password without limit.
 */
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:6,1');

    Route::middleware('role:ADMIN_ACADEMIC,LECTURER,ACADEMIC_ADVISOR')->group(function () {
        Route::get('/students', [StudentController::class, 'index']);
    });

    Route::middleware('role:ADMIN_ACADEMIC,LECTURER,ACADEMIC_ADVISOR,STUDENT')->group(function () {
        Route::get('/students/{studentId}', [StudentController::class, 'show']);
    });
});
