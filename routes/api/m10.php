<?php

use App\Http\Controllers\Api\V1\SupportingActivityController;
use Illuminate\Support\Facades\Route;

/*
 * M10 — supporting activities (FR-T1-035). Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php and must match docs/openapi.yaml exactly.
 *
 * The contract gives both operations to STUDENT and ADMIN_PRODI, and each has its own code:
 * a student records and reads their own rows, the academic administrator reads every row and
 * can file nothing, because the input carries no `studentId` — the controller answers 422
 * naming that field.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/supporting-activities', [SupportingActivityController::class, 'store'])
        ->middleware('can:supporting_activities.record');

    Route::get('/supporting-activities', [SupportingActivityController::class, 'index'])
        ->middleware('can:supporting_activities.view');
});
