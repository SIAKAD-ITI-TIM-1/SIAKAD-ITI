<?php

use App\Http\Controllers\Api\V1\LetterController;
use Illuminate\Support\Facades\Route;

/*
 * M08 — letters. Paths are relative to the api/v1 prefix set in bootstrap/app.php and must
 * match docs/openapi.yaml exactly.
 *
 * A student files and reads their own; BAAK reads every row. The validate endpoint is given
 * to ACADEMIC_ADVISOR and BAAK together, and the level in the body names which of them may
 * decide the stage.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/letters', [LetterController::class, 'index'])
        ->middleware('can:letters.view');

    Route::post('/letters', [LetterController::class, 'store'])
        ->middleware('can:letters.request');

    Route::post('/letters/{letterId}/validate', [LetterController::class, 'validate'])
        ->middleware('can:letters.validate');
});
