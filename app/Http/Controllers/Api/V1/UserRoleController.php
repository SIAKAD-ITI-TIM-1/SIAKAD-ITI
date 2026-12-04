<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RoleAssignmentRequest;
use App\Http\Resources\RoleAssignmentResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\RbacService;
use App\Support\AuditAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Who holds which role, and where (CR-2026-10 Paket A, issue #168).
 *
 * GET, POST /users/{userId}/roles and DELETE /users/{userId}/roles/{roleUserId}. All three ask
 * for `rbac.users.assign_role`, which only SUPERADMIN holds.
 *
 * The unit is the point of this endpoint. A role whose codes reach a whole study programme is
 * meaningless without one, and a role whose codes only reach the holder's own rows must not carry
 * one — so the refusals below are about the assignment, not about the request's shape, and each
 * names the field the caller has to fix.
 */
class UserRoleController extends Controller
{
    public function index(Request $request, string $userId, RbacService $rbac): JsonResponse
    {
        if (! DB::table('users')->where('user_id', $userId)->exists()) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $assignments = array_map(
            fn (object $row): array => (new RoleAssignmentResource($row))->resolve(),
            $rbac->assignmentsFor($userId),
        );

        return ApiResponse::ok($assignments, 'List retrieved successfully', 200, [
            'page' => 1,
            'limit' => count($assignments),
            'totalItems' => count($assignments),
            'totalPages' => 1,
        ]);
    }

    /**
     * POST /users/{userId}/roles — hand one role to one person, for one unit when it needs one.
     */
    public function store(
        RoleAssignmentRequest $request,
        string $userId,
        RbacService $rbac,
        AuditService $audit,
    ): JsonResponse {
        if (! DB::table('users')->where('user_id', $userId)->exists()) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $body = $request->validated();

        $result = $rbac->assignRole(
            $userId,
            $body['roleId'],
            $body['unitId'] ?? null,
            $request->user()?->user_id,
        );

        $refused = match ($result['outcome']) {
            'role_missing' => ['roleId', 'Role tidak ada'],
            'unit_required' => ['unitId', 'Role ini berlaku per program studi, isi unitId'],
            'unit_forbidden' => ['unitId', 'Role ini hanya menyentuh data pemegangnya, unitId harus kosong'],
            'unit_level' => ['unitId', 'Jenjang unit tidak cocok dengan cakupan role'],
            'duplicate' => ['roleId', 'Role ini sudah dipegang pada unit tersebut'],
            default => null,
        };

        if ($refused !== null) {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => $refused[0], 'message' => $refused[1]],
            ]);
        }

        $assignment = $result['assignment'];

        $audit->stateChanged($request, AuditAction::ROLE_USER_ASSIGNED, $userId, [
            'after' => [
                'roleUserId' => $assignment->role_user_id,
                'roleId' => $assignment->role_user_role_id,
                'unitId' => $assignment->role_user_unit_id,
            ],
        ]);

        return ApiResponse::ok(
            (new RoleAssignmentResource($assignment))->resolve(),
            'Role assigned successfully',
            201,
        );
    }

    /**
     * DELETE /users/{userId}/roles/{roleUserId} — revoke one assignment, not every copy of a role.
     */
    public function destroy(
        Request $request,
        string $userId,
        string $roleUserId,
        RbacService $rbac,
        AuditService $audit,
    ): JsonResponse {
        $result = $rbac->revokeRole($userId, $roleUserId);

        if ($result['outcome'] === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $audit->stateChanged($request, AuditAction::ROLE_USER_REVOKED, $userId, [
            'before' => $result['before'] + ['roleUserId' => $roleUserId],
        ]);

        return response()->json(null, 204);
    }
}
