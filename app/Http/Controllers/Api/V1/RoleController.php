<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RoleResource;
use App\Http\Responses\ApiResponse;
use App\Services\RbacService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /roles — every role with the matrix it holds (CR-2026-10 Paket A, issue #168).
 *
 * The whole list is answered at once: eight built-in roles plus whatever an admin adds is a
 * bounded set, and the matrix screen draws every row it receives. The contract declares no
 * filter here, so none is invented.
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
}
