<?php

use App\Http\Controllers\Api\V1\SupportingActivityController;
use Illuminate\Support\Facades\Route;

/*
 * M10 — supporting activities (FR-T1-035). Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php and must match docs/openapi.yaml exactly.
 *
 * The contract gives both operations the same two roles. A student files and reads their
 * own rows; `ADMIN_PRODI` reads every row and can file nothing, because the input carries
 * no `studentId` — the controller answers 422 naming that field.
 */
Route::middleware(['auth:sanctum', 'role:STUDENT,ADMIN_PRODI'])->group(function () {
    Route::get('/supporting-activities', [SupportingActivityController::class, 'index']);
    Route::post('/supporting-activities', [SupportingActivityController::class, 'store']);
});
