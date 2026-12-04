<?php

use App\Http\Controllers\Api\V1\QuestionnaireController;
use Illuminate\Support\Facades\Route;

/*
 * M05 — the lecturer questionnaire (FR-T1-026). Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php and must match docs/openapi.yaml exactly.
 *
 * Both operations answer the caller's own data: the contract gives the list to STUDENT and
 * ADMIN_PRODI and states "hanya data sendiri" for it, so an account without a student record gets
 * an empty page. Submitting is the student's alone.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/questionnaires', [QuestionnaireController::class, 'index'])
        ->middleware('can:questionnaires.view');

    Route::post('/questionnaires/{questionnaireId}/submit', [QuestionnaireController::class, 'submit'])
        ->middleware('can:questionnaires.submit');
});
