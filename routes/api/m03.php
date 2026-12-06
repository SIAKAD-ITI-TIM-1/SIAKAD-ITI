<?php

use App\Http\Controllers\Api\V1\KrsController;
use App\Http\Controllers\Api\V1\KrsMessageController;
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
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/krs', [KrsController::class, 'current'])->middleware('can:krs.view');
    Route::get('/krs/history', [KrsController::class, 'history'])->middleware('can:krs.view');

    // The timetable behind the plan (T-18). Every role the contract names reads it: a
    // student sees the meetings of the classes they chose, a lecturer or advisor the
    // classes they teach, the academic administrator the whole running period. The
    // narrowing lives in ScheduleService because the contract gives this endpoint no
    // query parameter to narrow with.
    Route::get('/schedules', [ScheduleController::class, 'index'])->middleware('can:schedules.view');

    // Leave, in three levels (FR-T1-060). A student files and reads their own; the three
    // approving roles read every request, because the advisor-to-student link the ERD
    // keeps in `student_periods` arrives with M04 and there is nothing to narrow it with.
    Route::get('/leaves', [LeaveController::class, 'index'])->middleware('can:leaves.view');

    Route::post('/leaves', [LeaveController::class, 'store'])->middleware('can:leaves.request');

    // One endpoint, three stages: the body names the stage, and the stage names the role
    // that may decide it, which the controller checks before touching the row.
    Route::post('/leaves/{leaveId}/approvals', [LeaveController::class, 'approve'])->middleware('can:leaves.approve');

    // Filling a plan belongs to the student whose plan it is, so these two stay on
    // the student role; an advisor acts through the validate endpoints instead.
    Route::post('/krs/{krsId}/items', [KrsController::class, 'addItem'])->middleware('can:krs.fill');
    Route::delete('/krs/{krsId}/items/{krsItemId}', [KrsController::class, 'removeItem'])->middleware('can:krs.fill');
    Route::post('/krs/submit', [KrsController::class, 'submit'])->middleware('can:krs.submit');

    // The advisor's two actions (US-T1-013). CR-2026-10 Paket B hangs the seat release
    // on the cancellation, so both are part of the same change.
    Route::post('/krs/{krsId}/validate', [KrsController::class, 'validate'])->middleware('can:krs.validate');
    Route::post('/krs/{krsId}/unvalidate', [KrsController::class, 'unvalidate'])->middleware('can:krs.unvalidate');

    // The permission BR-030 and BR-031 ask for. The contract names ACADEMIC_ADVISOR alone,
    // so an administrator keeps validating plans without receiving this decision.
    Route::post('/krs/{krsId}/advisor-approval', [KrsController::class, 'advisorApproval'])->middleware('can:krs.approve');

    // The conversation inside one plan (BR-T1-007, CR-2026-10 §5). Two readers only: the
    // student the plan belongs to and the advisor whose reach covers that student, which the
    // controller checks from the matrix rather than from a list of role names.
    Route::get('/krs/{krsId}/messages', [KrsMessageController::class, 'index'])->middleware('can:krs.messages.view');
    Route::post('/krs/{krsId}/messages', [KrsMessageController::class, 'store'])->middleware('can:krs.messages.send');
});
