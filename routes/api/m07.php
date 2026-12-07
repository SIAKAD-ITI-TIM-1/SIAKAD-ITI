<?php

use App\Http\Controllers\Api\V1\BillController;
use App\Http\Controllers\Api\V1\PaymentController;
use Illuminate\Support\Facades\Route;

/*
 * M07 — finance. Paths are relative to the api/v1 prefix set in bootstrap/app.php and
 * must match docs/openapi.yaml exactly.
 *
 * The contract gives the read to the student's own data plus ADMIN_PRODI and BAAK, and
 * issuing the Uang SKS bill to ADMIN_PRODI alone; the permission codes carry the same
 * split, so the narrowing is decided by the matrix rather than by a list of role names.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/bills', [BillController::class, 'index'])
        ->middleware('can:bills.view');

    Route::post('/bills/from-krs', [BillController::class, 'storeFromKrs'])
        ->middleware('can:bills.generate');

    // The four official channels are readable by every role the contract names;
    // the history and the act of paying belong to the student.
    Route::get('/payment-channels', [PaymentController::class, 'channels'])
        ->middleware('can:payment_channels.view');
    Route::get('/payments', [PaymentController::class, 'index'])
        ->middleware('can:payments.view');
    Route::post('/payments', [PaymentController::class, 'store'])
        ->middleware('can:payments.record');
});
