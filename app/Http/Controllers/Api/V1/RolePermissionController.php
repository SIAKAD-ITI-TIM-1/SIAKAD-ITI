<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RolePermissionMatrixRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\RbacService;
use App\Support\AuditAction;
use Illuminate\Http\JsonResponse;

/**
 * PUT /roles/{roleId}/permissions — the matrix of one role, replaced in one call
 * (CR-2026-10 Paket A, issue #168).
 *
 * The body is the whole matrix, not a diff: the screen sends what the checkboxes say, and the
 * server makes the table say the same. A partial update would leave the caller responsible for
 * knowing what was there before, which is the kind of thing that ends with two screens
 * disagreeing about who may publish grades.
 *
 * The audit row keeps both matrices, so "who could do what in March" stays answerable.
 */
class RolePermissionController extends Controller
{
    public function update(
        RolePermissionMatrixRequest $request,
        string $roleId,
        RbacService $rbac,
        AuditService $audit,
    ): JsonResponse {
        $result = $rbac->replaceMatrix($roleId, $request->validated()['items']);

        if (! $result['found']) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $audit->stateChanged($request, AuditAction::ROLE_MATRIX_UPDATED, $roleId, [
            'before' => $result['before'],
            'after' => $result['after'],
        ]);

        return ApiResponse::ok([
            'roleId' => $roleId,
            'items' => $result['after'],
        ], 'Role permissions updated successfully', 200);
    }
}
