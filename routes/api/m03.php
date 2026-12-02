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

    // Filling a plan belongs to the student whose plan it is, so these two stay on
    // the student role; an advisor acts through the validate endpoints instead.
    Route::middleware('role:STUDENT')->group(function () {
        Route::post('/krs/{krsId}/items', [KrsController::class, 'addItem']);
        Route::delete('/krs/{krsId}/items/{krsItemId}', [KrsController::class, 'removeItem']);
        Route::post('/krs/submit', [KrsController::class, 'submit']);
    });
});
