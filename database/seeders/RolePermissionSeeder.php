<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Copy the role → permission matrix into `role_permission` (ERD T51, CR-2026-10 Paket A).
 *
 * The pairs come from `grants` in config/permissions.php, which the contract already
 * drives: one row per (role, code) the contract's x-roles lists. What the config does not
 * say is how far each code reaches, so the scope is derived here by role and written down
 * as a table instead of guessed per row:
 *
 *   STUDENT, LECTURER            SELF            the caller's own record, or what is
 *                                                assigned to them (classes they teach,
 *                                                students they advise).
 *   ACADEMIC_ADVISOR, KAPRODI,
 *   ADMIN_PRODI, MBKM_ADVISOR    STUDY_PROGRAM   the study programme the assignment
 *                                                names in role_user_unit_id.
 *   BAAK                         UNIVERSITY      letters, bills, and the academic
 *                                                calendar belong to no single programme.
 *   SUPERADMIN                   UNIVERSITY      only the four rbac codes; academic
 *                                                actions still need their own permission.
 *
 * Two codes override the role: the audit log and the RBAC catalogue are system-level
 * reads whatever role holds them, so filtering them by a study programme would hide rows
 * that the reader is responsible for.
 *
 * The matrix is written with `upsert` on (role, permission), so re-running it corrects a
 * scope without duplicating a row and without renumbering an id.
 */
class RolePermissionSeeder extends Seeder
{
    private const SCOPE_BY_ROLE = [
        'STUDENT' => 'SELF',
        'LECTURER' => 'SELF',
        'ACADEMIC_ADVISOR' => 'STUDY_PROGRAM',
        'KAPRODI' => 'STUDY_PROGRAM',
        'ADMIN_PRODI' => 'STUDY_PROGRAM',
        'MBKM_ADVISOR' => 'STUDY_PROGRAM',
        'BAAK' => 'UNIVERSITY',
        'SUPERADMIN' => 'UNIVERSITY',
    ];

    /**
     * Pairs whose reach does not follow either the role or the code alone.
     *
     * `schedules.view` is the one that needs it: the academic administrator reads the whole
     * running period, while the advisor — who holds the same code — reads the classes they
     * teach, exactly as a lecturer does. The scope column is per row precisely so a code can
     * reach differently for two roles.
     */
    private const SCOPE_BY_PAIR = [
        'schedules.view|ACADEMIC_ADVISOR' => 'SELF',
    ];

    /**
     * Codes whose reach does not follow the role that holds them.
     */
    private const SCOPE_BY_PERMISSION = [
        'audit_logs.view' => 'UNIVERSITY',
        'rbac.roles.view' => 'UNIVERSITY',
        'rbac.roles.manage' => 'UNIVERSITY',
        'rbac.permissions.view' => 'UNIVERSITY',
        'rbac.users.assign_role' => 'UNIVERSITY',
    ];

    public function run(): void
    {
        $roleIds = DB::table('roles')->pluck('role_id', 'role_name');
        $permissionIds = DB::table('permissions')->pluck('permission_id', 'permission_code');

        $now = now();
        $rows = [];

        foreach (config('permissions.grants', []) as $code => $roleNames) {
            if (! isset($permissionIds[$code])) {
                continue;
            }

            foreach ($roleNames as $roleName) {
                if (! isset($roleIds[$roleName])) {
                    continue;
                }

                $rows[] = [
                    'role_permission_id' => 'rpm_'.$roleIds[$roleName].'_'.str_replace('.', '_', $code),
                    'role_permission_role_id' => $roleIds[$roleName],
                    'role_permission_permission_id' => $permissionIds[$code],
                    'role_permission_data_scope' => self::scopeFor($code, $roleName),
                    'role_permission_created_at' => $now,
                    'role_permission_updated_at' => $now,
                ];
            }
        }

        DB::table('role_permission')->upsert(
            $rows,
            ['role_permission_role_id', 'role_permission_permission_id'],
            ['role_permission_data_scope', 'role_permission_updated_at'],
        );
    }

    /**
     * How far one code reaches when one role holds it.
     */
    public static function scopeFor(string $code, string $roleName): string
    {
        return self::SCOPE_BY_PAIR[$code.'|'.$roleName]
            ?? self::SCOPE_BY_PERMISSION[$code]
            ?? self::SCOPE_BY_ROLE[$roleName]
            ?? 'STUDY_PROGRAM';
    }
}
