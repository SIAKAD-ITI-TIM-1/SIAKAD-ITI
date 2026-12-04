<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\RbacService;
use App\Support\AuditAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The role side of dynamic RBAC (CR-2026-10 Paket A, issue #168).
 *
 * GET /roles, POST /roles, PUT and DELETE /roles/{roleId}. Every route asks for a permission
 * (`rbac.roles.view` or `rbac.roles.manage`), which only SUPERADMIN holds — so an administrator
 * of a study programme cannot hand themselves authority, and the ledger that says who could do
 * what lives in `audit_logs` with the before and after of every change.
 *
 * The list is answered whole: eight built-in roles plus whatever an admin adds is a bounded set,
 * and the matrix screen draws every row it receives.
 */
class RoleController extends Controller
{
    public function index(Request $request, RbacService $rbac): JsonResponse
    {
        $roles = array_map(
            fn (object $role): array => (new RoleResource($role))->resolve(),
            $rbac->rolesWithMatrix(),
        );

        return ApiResponse::ok($roles, 'List retrieved successfully', 200, [
            'page' => 1,
            'limit' => count($roles),
            'totalItems' => count($roles),
            'totalPages' => 1,
        ]);
    }

    /**
     * POST /roles — a role an admin names. It starts with an empty matrix on purpose: a role
     * that arrived holding something would be authority nobody asked for.
     */
    public function store(StoreRoleRequest $request, RbacService $rbac, AuditService $audit): JsonResponse
    {
        $result = $rbac->createRole($request->validated());

        if (! $result['created']) {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => $result['field'], 'message' => 'Nama role sudah dipakai'],
            ]);
        }

        $role = $result['role'];

        $audit->stateChanged($request, AuditAction::ROLE_CREATED, $role->role_id, [
            'after' => [
                'name' => $role->role_name,
                'displayName' => $role->role_display_name,
                'isSystem' => (bool) $role->role_is_system,
                'isPreset' => (bool) $role->role_is_preset,
                'description' => $role->role_description,
            ],
        ]);

        return ApiResponse::ok((new RoleResource($role))->resolve(), 'Role created successfully', 201);
    }

    /**
     * PUT /roles/{roleId} — the name a screen shows and the description. The slug never moves,
     * so a system or preset role passes through here untouched by design, not by accident.
     */
    public function update(UpdateRoleRequest $request, string $roleId, RbacService $rbac, AuditService $audit): JsonResponse
    {
        $result = $rbac->updateRole($roleId, $request->validated());

        if (! $result['found']) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $role = $result['role'];

        $audit->stateChanged($request, AuditAction::ROLE_UPDATED, $roleId, [
            'before' => $result['before'],
            'after' => [
                'name' => $role->role_name,
                'displayName' => $role->role_display_name,
                'isSystem' => (bool) $role->role_is_system,
                'isPreset' => (bool) $role->role_is_preset,
                'description' => $role->role_description,
            ],
        ]);

        return ApiResponse::ok((new RoleResource($role))->resolve(), 'Role updated successfully', 200);
    }

    /**
     * DELETE /roles/{roleId} — only a role nobody holds. Two refusals, both 422 because the
     * contract declares no 409 here: a system role, and a role a `role_user` row still points at.
     */
    public function destroy(Request $request, string $roleId, RbacService $rbac, AuditService $audit): JsonResponse
    {
        $result = $rbac->deleteRole($roleId);

        if ($result['outcome'] === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if ($result['outcome'] === 'system') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'roleId', 'message' => 'Role sistem tidak boleh dihapus'],
            ]);
        }

        if ($result['outcome'] === 'in_use') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'roleId', 'message' => 'Role masih dipegang pengguna, cabut penugasannya dulu'],
            ]);
        }

        $audit->stateChanged($request, AuditAction::ROLE_DELETED, $roleId, ['before' => $result['before']]);

        return response()->json(null, 204);
    }
}
