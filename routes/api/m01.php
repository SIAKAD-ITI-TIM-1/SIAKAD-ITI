<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\RolePermissionController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Controllers\Api\V1\UserRoleController;
use Illuminate\Support\Facades\Route;

/*
 * M01 — authentication and users. Paths are relative to the api/v1 prefix set in
 * bootstrap/app.php; they must match docs/openapi.yaml exactly.
 *
 * Sign-in is public on purpose and carries the `login` limiter (per client and per
 * identifier, defined in AppServiceProvider). Change-password repeats a credential,
 * so it gets a plain per-client limit; without one a stolen token could be used to
 * guess the old password without limit.
 */
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:6,1');

    // Student records. The list is for the staff roles the contract names; one
    // record also for the student behind it, and the controller enforces the
    // "own data only" rule the contract adds for that role.
    Route::get('/students', [StudentController::class, 'index'])->middleware('can:students.view');

    Route::get('/students/{studentId}', [StudentController::class, 'show'])->middleware('can:students.view_record');

    // Writing a student also creates or removes the account behind it, so it stays
    // with the academic admin alone.
    Route::post('/students', [StudentController::class, 'store'])->middleware('can:students.create');
    Route::put('/students/{studentId}', [StudentController::class, 'update'])->middleware('can:students.update');
    Route::delete('/students/{studentId}', [StudentController::class, 'destroy'])->middleware('can:students.delete');

    // The photo lives on the account behind the record: the admin may change any, a
    // student only their own, which the controller checks because only it has the row.
    //
    // PHP fills `$_FILES` for POST bodies only, so a browser or a form library reaches
    // these two as POST with `_method=PUT` (or `_method=DELETE`); Laravel's method
    // override turns that into the route below and the contract path stays the same.
    Route::get('/students/{studentId}/photo', [StudentController::class, 'showPhoto'])->middleware('can:students.photo_view');
    Route::put('/students/{studentId}/photo', [StudentController::class, 'uploadPhoto'])->middleware('can:students.photo_manage');
    Route::delete('/students/{studentId}/photo', [StudentController::class, 'deletePhoto'])->middleware('can:students.photo_manage');

    // Authority (CR-2026-10 Paket A, issue #168). Both codes belong to SUPERADMIN alone:
    // an admin who may hand out authority is the one who reads what there is to hand out.
    Route::get('/roles', [RoleController::class, 'index'])->middleware('can:rbac.roles.view');
    Route::post('/roles', [RoleController::class, 'store'])->middleware('can:rbac.roles.manage');
    Route::put('/roles/{roleId}', [RoleController::class, 'update'])->middleware('can:rbac.roles.manage');
    Route::delete('/roles/{roleId}', [RoleController::class, 'destroy'])->middleware('can:rbac.roles.manage');
    Route::put('/roles/{roleId}/permissions', [RolePermissionController::class, 'update'])->middleware('can:rbac.roles.manage');
    Route::get('/permissions', [PermissionController::class, 'index'])->middleware('can:rbac.permissions.view');

    // Who holds which role, and for which programme. The unit is what makes an assignment
    // meaningful for a role whose codes reach a whole study programme.
    Route::get('/users/{userId}/roles', [UserRoleController::class, 'index'])->middleware('can:rbac.users.assign_role');
    Route::post('/users/{userId}/roles', [UserRoleController::class, 'store'])->middleware('can:rbac.users.assign_role');
    Route::delete('/users/{userId}/roles/{roleUserId}', [UserRoleController::class, 'destroy'])->middleware('can:rbac.users.assign_role');
});
