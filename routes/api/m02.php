<?php

use App\Http\Controllers\Api\V1\CourseController;
use Illuminate\Support\Facades\Route;

/*
 * M02 — master data. Paths are relative to the api/v1 prefix set in bootstrap/app.php
 * and must match docs/openapi.yaml exactly.
 *
 * Every role in the contract may read the catalogue; only ADMIN_ACADEMIC may write
 * to it (the write routes arrive with the next pull request).
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/courses', [CourseController::class, 'index'])
        ->middleware('role:STUDENT,LECTURER,ACADEMIC_ADVISOR,MBKM_ADVISOR,ADMIN_ACADEMIC,KAPRODI,BAAK');
});
