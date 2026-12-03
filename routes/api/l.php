<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use Illuminate\Support\Facades\Route;

/*
 * L — cross-cutting. The audit log is read-only: no route writes, updates, or deletes
 * a row, because the application writes them as events happen.
 *
 * Only ADMIN_PRODI may read it. BAAK does not get access: the rows carry the IP and
 * the actions of every role, which is system administration, not finance or letters.
 */
Route::middleware(['auth:sanctum', 'role:ADMIN_PRODI'])->group(function () {
    Route::get('/audit-logs', [AuditLogController::class, 'index']);
});
