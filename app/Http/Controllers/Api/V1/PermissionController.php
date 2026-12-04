<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PermissionResource;
use App\Http\Responses\ApiResponse;
use App\Services\RbacService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /permissions — the catalogue the matrix screen is drawn from (CR-2026-10 Paket A).
 *
 * Ordered by group, then by code, because that is the order the screen paints: one block per
 * prefix (`krs`, `grades`, `rbac`, …) and the codes inside it alphabetically. Reading it is a
 * permission of its own (`rbac.permissions.view`), which only SUPERADMIN holds — an admin who
 * may hand out authority is the one who needs to see what there is to hand out.
 */
class PermissionController extends Controller
{
    public function index(Request $request, RbacService $rbac): JsonResponse
    {
        $permissions = array_map(
            fn (object $permission): array => (new PermissionResource($permission))->resolve(),
            $rbac->permissions(),
        );

        return ApiResponse::ok($permissions, 'List retrieved successfully', 200, [
            'page' => 1,
            'limit' => count($permissions),
            'totalItems' => count($permissions),
            'totalPages' => 1,
        ]);
    }
}
