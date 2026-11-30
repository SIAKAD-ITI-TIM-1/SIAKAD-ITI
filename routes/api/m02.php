<?php

use App\Http\Controllers\Api\V1\CourseController;
use Illuminate\Support\Facades\Route;

/*
 * M02 — master data. Paths are relative to the api/v1 prefix set in bootstrap/app.php
 * and must match docs/openapi.yaml exactly.
 *
 * Every role in the contract may read the catalogue; only ADMIN_ACADEMIC may write.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/courses', [CourseController::class, 'index'])
        ->middleware('role:STUDENT,LECTURER,ACADEMIC_ADVISOR,MBKM_ADVISOR,ADMIN_ACADEMIC,KAPRODI,BAAK');

    Route::middleware('role:ADMIN_ACADEMIC')->group(function () {
        Route::post('/courses', [CourseController::class, 'store']);
        Route::put('/courses/{courseId}', [CourseController::class, 'update']);
        Route::delete('/courses/{courseId}', [CourseController::class, 'destroy']);
    });
});
