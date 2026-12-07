<?php

use App\Http\Controllers\Api\V1\LetterController;
use Illuminate\Support\Facades\Route;

/*
 * M08 — letters. Paths are relative to the api/v1 prefix set in bootstrap/app.php and must
 * match docs/openapi.yaml exactly.
 *
 * A student files and reads their own; BAAK reads every row. The validation endpoint that
 * decides the two levels arrives in a second pull request.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/letters', [LetterController::class, 'index'])
        ->middleware('can:letters.view');

    Route::post('/letters', [LetterController::class, 'store'])
        ->middleware('can:letters.request');
});
