<?php

use App\Http\Controllers\Api\V1\ThesisSupervisorController;
use Illuminate\Support\Facades\Route;

/*
 * M12 — tugas akhir. Paths are relative to the api/v1 prefix set in bootstrap/app.php and
 * must match docs/openapi.yaml exactly.
 *
 * The student and the named lecturers read the assignment; only ADMIN_PRODI writes it.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/theses/{thesisId}/supervisors', [ThesisSupervisorController::class, 'index'])->middleware('can:thesis_supervisors.view');
    Route::post('/theses/{thesisId}/supervisors', [ThesisSupervisorController::class, 'store'])->middleware('can:thesis_supervisors.manage');
    Route::delete('/theses/{thesisId}/supervisors/{thesisSupervisorId}', [ThesisSupervisorController::class, 'destroy'])->middleware('can:thesis_supervisors.manage');
});
