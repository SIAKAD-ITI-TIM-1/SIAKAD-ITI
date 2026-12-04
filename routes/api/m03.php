<?php

use App\Http\Controllers\Api\V1\KrsController;
use App\Http\Controllers\Api\V1\LeaveController;
use App\Http\Controllers\Api\V1\ScheduleController;
use Illuminate\Support\Facades\Route;

/*
 * M03 — academic core. Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php and must match docs/openapi.yaml exactly.
 *
 * Reading a plan is for the student's own data, which the contract allows for the
 * three roles below. A staff account has no student record, so it reads nothing.
 */
$reader = 'role:STUDENT,ACADEMIC_ADVISOR,ADMIN_PRODI';

Route::middleware('auth:sanctum')->group(function () use ($reader) {
    Route::middleware($reader)->group(function () {
        Route::get('/krs', [KrsController::class, 'current']);
        Route::get('/krs/history', [KrsController::class, 'history']);
    });

    // The timetable behind the plan (T-18). Every role the contract names reads it: a
    // student sees the meetings of the classes they chose, a lecturer or advisor the
    // classes they teach, the academic administrator the whole running period. The
    // narrowing lives in ScheduleService because the contract gives this endpoint no
    // query parameter to narrow with.
    Route::middleware('role:STUDENT,LECTURER,ACADEMIC_ADVISOR,ADMIN_PRODI')->group(function () {
        Route::get('/schedules', [ScheduleController::class, 'index']);
    });

    // Leave, in three levels (FR-T1-060). A student files and reads their own; the three
    // approving roles read every request, because the advisor-to-student link the ERD
    // keeps in `student_periods` arrives with M04 and there is nothing to narrow it with.
    Route::middleware('role:STUDENT,ACADEMIC_ADVISOR,KAPRODI,BAAK')->group(function () {
        Route::get('/leaves', [LeaveController::class, 'index']);
    });

    Route::middleware('role:STUDENT')->group(function () {
        Route::post('/leaves', [LeaveController::class, 'store']);
    });

    // One endpoint, three stages: the body names the stage, and the stage names the role
    // that may decide it, which the controller checks before touching the row.
    Route::middleware('role:ACADEMIC_ADVISOR,KAPRODI,BAAK')->group(function () {
        Route::post('/leaves/{leaveId}/approvals', [LeaveController::class, 'approve']);
    });

    // Filling a plan belongs to the student whose plan it is, so these two stay on
    // the student role; an advisor acts through the validate endpoints instead.
    Route::middleware('role:STUDENT')->group(function () {
        Route::post('/krs/{krsId}/items', [KrsController::class, 'addItem']);
        Route::delete('/krs/{krsId}/items/{krsItemId}', [KrsController::class, 'removeItem']);
        Route::post('/krs/submit', [KrsController::class, 'submit']);
    });

    // The advisor's two actions (US-T1-013). CR-2026-10 Paket B hangs the seat release
    // on the cancellation, so both are part of the same change.
    Route::middleware('role:ACADEMIC_ADVISOR,ADMIN_PRODI')->group(function () {
        Route::post('/krs/{krsId}/validate', [KrsController::class, 'validate']);
        Route::post('/krs/{krsId}/unvalidate', [KrsController::class, 'unvalidate']);
    });

    // The permission BR-030 and BR-031 ask for. The contract names ACADEMIC_ADVISOR alone,
    // so an administrator keeps validating plans without receiving this decision.
    Route::middleware('role:ACADEMIC_ADVISOR')->group(function () {
        Route::post('/krs/{krsId}/advisor-approval', [KrsController::class, 'advisorApproval']);
    });
});
