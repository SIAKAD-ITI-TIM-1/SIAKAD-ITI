<?php

use App\Http\Controllers\Api\V1\KrsController;
use Illuminate\Support\Facades\Route;

/*
 * M03 — academic core. Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php and must match docs/openapi.yaml exactly.
 *
 * Reading a plan is for the student's own data, which the contract allows for the
 * three roles below. A staff account has no student record, so it reads nothing.
 */
$reader = 'role:STUDENT,ACADEMIC_ADVISOR,ADMIN_ACADEMIC';

Route::middleware('auth:sanctum')->group(function () use ($reader) {
    Route::middleware($reader)->group(function () {
        Route::get('/krs', [KrsController::class, 'current']);
        Route::get('/krs/history', [KrsController::class, 'history']);
    });
});
