<?php

use App\Http\Controllers\Api\V1\GradeController;
use App\Http\Controllers\Api\V1\StudyResultController;
use Illuminate\Support\Facades\Route;

/*
 * M04 — grades and study results. Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php and must match docs/openapi.yaml exactly.
 *
 * A grade belongs to three readers: the lecturer teaching the class, the academic
 * administrator, and the student behind the row. The narrowing lives in GradeService,
 * because the contract gives this endpoint only three filters to narrow with.
 */
$reader = 'role:LECTURER,ADMIN_PRODI,STUDENT';

Route::middleware('auth:sanctum')->group(function () use ($reader) {
    Route::middleware($reader)->group(function () {
        Route::get('/grades', [GradeController::class, 'index']);
    });

    // Writing a grade belongs to the lecturer who teaches the class and to the academic
    // administrator; which class is whose is checked in the controller, because only the
    // row knows its class.
    Route::middleware('role:LECTURER,ADMIN_PRODI')->group(function () {
        Route::put('/grades/{gradeId}', [GradeController::class, 'update']);
        Route::post('/classes/{classId}/grades/publish', [GradeController::class, 'publish']);
        Route::post('/classes/{classId}/grades/lock', [GradeController::class, 'lock']);
    });

    // Taking a lock off is the academic administrator's alone (FR-T1-058 AC 4): a lecturer
    // who could unlock their own grade would keep the audited open-and-change path open.
    Route::middleware('role:ADMIN_PRODI')->group(function () {
        Route::post('/grades/{gradeId}/unlock', [GradeController::class, 'unlock']);
    });

    // The three study-results readings. The contract names four roles but gives none of them
    // a way to name a student, so each caller reads their own record; a staff account without
    // a student row is answered 404, and the gap is worth a contract change.
    Route::middleware('role:STUDENT,ACADEMIC_ADVISOR,ADMIN_PRODI,BAAK')->group(function () {
        Route::get('/khs', [StudyResultController::class, 'khs']);
        Route::get('/transcript', [StudyResultController::class, 'transcript']);
        Route::get('/progress', [StudyResultController::class, 'progress']);
        Route::get('/semester-status', [StudyResultController::class, 'semesterStatus']);
        Route::get('/retakes', [StudyResultController::class, 'retakes']);
    });
});
