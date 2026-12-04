<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Reads of the authority tables (CR-2026-10 Paket A, issue #168): the role list with the
 * matrix each role holds, and the permission catalogue itself.
 *
 * Both are few rows and bounded — eight roles, 101 codes, 299 pairs — so they are read
 * whole and grouped in PHP rather than paged. Nothing is cached: an admin who moves a
 * permission has to see the new matrix on the next read, which is the same promise the
 * gate makes on every request.
 */
class RbacService
{
    /**
     * Every role, ordered by name, each carrying the permissions it holds.
     *
     * @return array<int, object>
     */
    public function rolesWithMatrix(): array
    {
        $roles = DB::table('roles')
            ->orderBy('role_name')
            ->get(['role_id', 'role_name', 'role_display_name', 'role_is_system', 'role_is_preset', 'role_description', 'role_created_at', 'role_updated_at'])
            ->keyBy('role_id');

        $items = DB::table('role_permission')
            ->join('permissions', 'permission_id', '=', 'role_permission_permission_id')
            ->orderBy('permission_code')
            ->get(['role_permission_role_id', 'permission_id', 'role_permission_data_scope']);

        foreach ($roles as $role) {
            $role->permissions = [];
        }

        foreach ($items as $item) {
            $roles[$item->role_permission_role_id]->permissions[] = [
                'permissionId' => $item->permission_id,
                'dataScope' => $item->role_permission_data_scope,
            ];
        }

        return array_values($roles->all());
    }

    /**
     * The catalogue, grouped by module for the matrix screen: the group is the part of the
     * code before the dot, so the screen can lay one block per module without a second list.
     *
     * @return array<int, object>
     */
    public function permissions(): array
    {
        return DB::table('permissions')
            ->orderBy('permission_group')
            ->orderBy('permission_code')
            ->get(['permission_id', 'permission_code', 'permission_group', 'permission_label', 'permission_description'])
            ->all();
    }
}
