<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use Illuminate\Support\Facades\Route;

/*
 * L — cross-cutting. The audit log is read-only: no route writes, updates, or deletes
 * a row, because the application writes them as events happen.
 *
 * Reading it is a permission, not a role: the catalogue gives `audit_logs.view` to the
 * academic administrator alone, and Gate::before refuses SUPERADMIN the same read because
 * its escape stops at `rbac.` (CR-2026-10 §9 decision 1). The rows carry the IP and the
 * actions of every role, which is system administration, not finance or letters.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit_logs.view');
});
