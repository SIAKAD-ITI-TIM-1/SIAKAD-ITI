<?php

use App\Http\Controllers\Api\V1\ConsultationMessageController;
use Illuminate\Support\Facades\Route;

/*
 * M11 — konsultasi akademik. Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php and must match docs/openapi.yaml exactly.
 *
 * Only the student who opened the session and the advisor it names hold these two codes.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/consultations/{consultationId}/messages', [ConsultationMessageController::class, 'index'])->middleware('can:consultations.messages.view');
    Route::post('/consultations/{consultationId}/messages', [ConsultationMessageController::class, 'store'])->middleware('can:consultations.messages.send');
});
