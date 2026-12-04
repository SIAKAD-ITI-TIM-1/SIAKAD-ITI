<?php

use App\Http\Controllers\Api\V1\AttendanceController;
use Illuminate\Support\Facades\Route;

/*
 * M06 — attendance per meeting (FR-T1-011). Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php and must match docs/openapi.yaml exactly.
 *
 * Reading belongs to STUDENT, LECTURER, and ADMIN_PRODI, and each is narrowed: a student reads
 * their own record, a lecturer the classes they teach, an administrator the programmes their
 * assignment names. Writing belongs to the lecturer of the class and to the administrator.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/attendances', [AttendanceController::class, 'index'])
        ->middleware('can:attendances.view');

    Route::put('/attendances/{attendanceId}', [AttendanceController::class, 'update'])
        ->middleware('can:attendances.record');
});
