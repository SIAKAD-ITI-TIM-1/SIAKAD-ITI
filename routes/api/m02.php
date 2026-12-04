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
 * Every role in the contract may read master data; only ADMIN_PRODI may write it.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/study-programs', [MasterDataController::class, 'studyPrograms'])->middleware('can:study_programs.view');
    Route::get('/curricula', [MasterDataController::class, 'curricula'])->middleware('can:curricula.view');
    Route::get('/courses', [CourseController::class, 'index'])->middleware('can:courses.view');
    Route::get('/classes', [ClassController::class, 'index'])->middleware('can:classes.view');
    Route::get('/academic-periods', [AcademicPeriodController::class, 'index'])->middleware('can:academic_periods.view');
    Route::get('/academic-periods/active', [AcademicPeriodController::class, 'active'])->middleware('can:academic_periods.view');
    Route::get('/lecturers', [LecturerController::class, 'index'])->middleware('can:lecturers.view');
    Route::get('/lecturers/{lecturerId}', [LecturerController::class, 'show'])->middleware('can:lecturers.view');

    // The prerequisites of one course: reading is master data like the rest of M02,
    // writing is the academic admin's (CR-2026-09).
    Route::get('/courses/{courseId}/prerequisites', [CoursePrerequisiteController::class, 'index'])->middleware('can:courses.prerequisites_view');

    Route::post('/courses', [CourseController::class, 'store'])->middleware('can:courses.create');
    Route::put('/courses/{courseId}', [CourseController::class, 'update'])->middleware('can:courses.update');
    Route::delete('/courses/{courseId}', [CourseController::class, 'destroy'])->middleware('can:courses.delete');

    Route::post('/classes', [ClassController::class, 'store'])->middleware('can:classes.create');
    Route::delete('/classes/{classId}', [ClassController::class, 'destroy'])->middleware('can:classes.delete');

    Route::post('/courses/{courseId}/prerequisites', [CoursePrerequisiteController::class, 'store'])->middleware('can:courses.prerequisites_manage');
    Route::delete('/courses/{courseId}/prerequisites/{coursePrerequisiteId}', [CoursePrerequisiteController::class, 'destroy'])->middleware('can:courses.prerequisites_manage');

    Route::put('/academic-periods/{academicPeriodId}', [AcademicPeriodController::class, 'update'])->middleware('can:academic_periods.update');

    Route::post('/lecturers', [LecturerController::class, 'store'])->middleware('can:lecturers.create');
    Route::put('/lecturers/{lecturerId}', [LecturerController::class, 'update'])->middleware('can:lecturers.update');
    Route::delete('/lecturers/{lecturerId}', [LecturerController::class, 'destroy'])->middleware('can:lecturers.delete');
});
