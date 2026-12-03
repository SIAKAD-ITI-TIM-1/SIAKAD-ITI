<?php

use App\Http\Controllers\Api\V1\AcademicPeriodController;
use App\Http\Controllers\Api\V1\ClassController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\CoursePrerequisiteController;
use App\Http\Controllers\Api\V1\LecturerController;
use App\Http\Controllers\Api\V1\MasterDataController;
use Illuminate\Support\Facades\Route;

/*
 * M02 — master data. Paths are relative to the api/v1 prefix set in bootstrap/app.php
 * and must match docs/openapi.yaml exactly.
 *
 * Every role in the contract may read master data; only ADMIN_ACADEMIC may write it.
 */
$reader = 'role:STUDENT,LECTURER,ACADEMIC_ADVISOR,MBKM_ADVISOR,ADMIN_ACADEMIC,KAPRODI,BAAK';

Route::middleware('auth:sanctum')->group(function () use ($reader) {
    Route::middleware($reader)->group(function () {
        Route::get('/study-programs', [MasterDataController::class, 'studyPrograms']);
        Route::get('/curricula', [MasterDataController::class, 'curricula']);
        Route::get('/courses', [CourseController::class, 'index']);
        Route::get('/classes', [ClassController::class, 'index']);
        Route::get('/academic-periods', [AcademicPeriodController::class, 'index']);
        Route::get('/academic-periods/active', [AcademicPeriodController::class, 'active']);
        Route::get('/lecturers', [LecturerController::class, 'index']);
        Route::get('/lecturers/{lecturerId}', [LecturerController::class, 'show']);

        // The prerequisites of one course: reading is master data like the rest of M02,
        // writing is the academic admin's (CR-2026-09).
        Route::get('/courses/{courseId}/prerequisites', [CoursePrerequisiteController::class, 'index']);
    });

    Route::middleware('role:ADMIN_ACADEMIC')->group(function () {
        Route::post('/courses', [CourseController::class, 'store']);
        Route::put('/courses/{courseId}', [CourseController::class, 'update']);
        Route::delete('/courses/{courseId}', [CourseController::class, 'destroy']);

        Route::post('/classes', [ClassController::class, 'store']);
        Route::delete('/classes/{classId}', [ClassController::class, 'destroy']);

        Route::post('/courses/{courseId}/prerequisites', [CoursePrerequisiteController::class, 'store']);
        Route::delete('/courses/{courseId}/prerequisites/{coursePrerequisiteId}', [CoursePrerequisiteController::class, 'destroy']);

        Route::put('/academic-periods/{academicPeriodId}', [AcademicPeriodController::class, 'update']);

        Route::post('/lecturers', [LecturerController::class, 'store']);
        Route::put('/lecturers/{lecturerId}', [LecturerController::class, 'update']);
        Route::delete('/lecturers/{lecturerId}', [LecturerController::class, 'destroy']);
    });
});
