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

    // Student records. The list is for the staff roles the contract names; one
    // record also for the student behind it, and the controller enforces the
    // "own data only" rule the contract adds for that role.
    Route::middleware('role:ADMIN_ACADEMIC,LECTURER,ACADEMIC_ADVISOR')->group(function () {
        Route::get('/students', [StudentController::class, 'index']);
    });

    Route::middleware('role:ADMIN_ACADEMIC,LECTURER,ACADEMIC_ADVISOR,STUDENT')->group(function () {
        Route::get('/students/{studentId}', [StudentController::class, 'show']);
    });

    // Writing a student also creates or removes the account behind it, so it stays
    // with the academic admin alone.
    Route::middleware('role:ADMIN_ACADEMIC')->group(function () {
        Route::post('/students', [StudentController::class, 'store']);
        Route::put('/students/{studentId}', [StudentController::class, 'update']);
        Route::delete('/students/{studentId}', [StudentController::class, 'destroy']);
    });

    // The photo lives on the account behind the record: the admin may change any, a
    // student only their own, which the controller checks because only it has the row.
    //
    // PHP fills `$_FILES` for POST bodies only, so a browser or a form library reaches
    // these two as POST with `_method=PUT` (or `_method=DELETE`); Laravel's method
    // override turns that into the route below and the contract path stays the same.
    Route::middleware('role:ADMIN_ACADEMIC,STUDENT')->group(function () {
        Route::get('/students/{studentId}/photo', [StudentController::class, 'showPhoto']);
        Route::put('/students/{studentId}/photo', [StudentController::class, 'uploadPhoto']);
        Route::delete('/students/{studentId}/photo', [StudentController::class, 'deletePhoto']);
    });
});
