<?php

use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Support\Facades\Route;

/*
 * M01 — authentication and users. Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php; they must match docs/openapi.yaml exactly.
 *
 * Sign-in is public on purpose, so it carries its own rate limit: six attempts a
 * minute per client, enough for a typo, too slow for credential stuffing.
 */
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
