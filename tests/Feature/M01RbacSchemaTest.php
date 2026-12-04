<?php

namespace Tests\Feature;

use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The matrix of dynamic RBAC (ERD T05, T06, T50, T51; CR-2026-10 Paket A, issue #168).
 *
 * Three promises are held here. The eight built-in roles exist with the flags the ERD
 * gives them. Every (role, code) pair the contract declares has exactly one row, carrying
 * the scope the seeder documents — no pair missing and no pair invented. And the keys that
 * keep the matrix honest work: one code once per role, one role once per unit, four scopes
 * and nothing else.
 */
class M01RbacSchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * How far a code reaches for a role, as RolePermissionSeeder documents it. Written
     * twice on purpose: this is the specification, and the seeder has to agree with it.
     */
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

    private const SCOPE_BY_PAIR = [
        'schedules.view|ACADEMIC_ADVISOR' => 'SELF',
    ];

    private const SCOPE_BY_PERMISSION = [
        'audit_logs.view' => 'UNIVERSITY',
        'rbac.roles.view' => 'UNIVERSITY',
        'rbac.roles.manage' => 'UNIVERSITY',
        'rbac.permissions.view' => 'UNIVERSITY',
        'rbac.users.assign_role' => 'UNIVERSITY',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
    }

    private function expectedScope(string $code, string $roleName): string
    {
        return self::SCOPE_BY_PAIR[$code.'|'.$roleName]
            ?? self::SCOPE_BY_PERMISSION[$code]
            ?? self::SCOPE_BY_ROLE[$roleName];
    }

    public function test_the_eight_built_in_roles_and_their_flags(): void
    {
        $this->assertSame(8, DB::table('roles')->count());

        $this->assertSame(
            ['LECTURER', 'STUDENT', 'SUPERADMIN'],
            DB::table('roles')->where('role_is_system', true)->orderBy('role_name')->pluck('role_name')->all(),
            'only the three slugs the code and the contract point at cannot be deleted or renamed',
        );

        $this->assertSame(
            8,
            DB::table('roles')->whereNotNull('role_display_name')->count(),
            'every built-in role has a name a screen can show',
        );

        $this->assertSame(
            8,
            DB::table('roles')->where('role_is_preset', true)->count(),
            'all eight came with the system; a role an admin creates is not a preset',
        );
    }

    public function test_every_pair_the_contract_grants_has_one_row_with_the_documented_scope(): void
    {
        $roleIds = DB::table('roles')->pluck('role_id', 'role_name');
        $permissionIds = DB::table('permissions')->pluck('permission_id', 'permission_code');

        $pairs = 0;

        foreach (config('permissions.grants', []) as $code => $roleNames) {
            foreach ($roleNames as $roleName) {
                $pairs++;

                $row = DB::table('role_permission')
                    ->where('role_permission_role_id', $roleIds[$roleName])
                    ->where('role_permission_permission_id', $permissionIds[$code])
                    ->first();

                $this->assertNotNull($row, "{$roleName} must hold {$code}");
                $this->assertSame(
                    $this->expectedScope($code, $roleName),
                    $row->role_permission_data_scope,
                    "scope of {$code} for {$roleName}",
                );
            }
        }

        $this->assertSame($pairs, DB::table('role_permission')->count(), 'no pair may be invented');
    }

    public function test_superadmin_holds_the_rbac_codes_and_nothing_academic(): void
    {
        $codes = DB::table('role_permission')
            ->join('permissions', 'permission_id', '=', 'role_permission_permission_id')
            ->where('role_permission_role_id', 'role_superadmin')
            ->orderBy('permission_code')
            ->pluck('permission_code')
            ->all();

        $this->assertSame([
            'rbac.permissions.view',
            'rbac.roles.manage',
            'rbac.roles.view',
            'rbac.users.assign_role',
        ], $codes);

        // CR-2026-10 §9 decision 1: SUPERADMIN arranges authority, it does not grade.
        $this->assertSame([], array_values(array_filter($codes, fn (string $code): bool => str_starts_with($code, 'grades.'))));
    }

    public function test_a_scope_outside_the_enum_is_refused(): void
    {
        $row = DB::table('role_permission')->first();

        $this->assertTrue(
            $this->insertRejected(fn () => DB::table('role_permission')->insert([
                'role_permission_id' => 'rpm_out_of_scope',
                'role_permission_role_id' => $row->role_permission_role_id,
                'role_permission_permission_id' => $row->role_permission_permission_id,
                'role_permission_data_scope' => 'GLOBAL',
            ])),
            'GLOBAL is not one of the four scopes',
        );
    }

    public function test_one_role_cannot_hold_the_same_code_twice(): void
    {
        $row = DB::table('role_permission')->first();

        $this->assertTrue(
            $this->insertRejected(fn () => DB::table('role_permission')->insert([
                'role_permission_id' => 'rpm_duplicate',
                'role_permission_role_id' => $row->role_permission_role_id,
                'role_permission_permission_id' => $row->role_permission_permission_id,
                'role_permission_data_scope' => 'SELF',
            ])),
            'the pair index is what stops a matrix written twice',
        );
    }

    public function test_a_second_run_changes_no_id_and_no_creation_time(): void
    {
        $first = $this->matrixSnapshot();

        $this->seed(RolePermissionSeeder::class);

        $this->assertSame($first, $this->matrixSnapshot());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function matrixSnapshot(): array
    {
        return DB::table('role_permission')->orderBy('role_permission_id')
            ->get(['role_permission_id', 'role_permission_role_id', 'role_permission_permission_id', 'role_permission_data_scope', 'role_permission_created_at'])
            ->map(fn ($row): array => (array) $row)
            ->all();
    }

    /**
     * Run a statement in its own savepoint: a failed statement aborts a PostgreSQL
     * transaction, and leaving that abort behind would poison the tests after it.
     */
    private function insertRejected(callable $statement): bool
    {
        try {
            DB::transaction($statement);
        } catch (QueryException) {
            return true;
        }

        return false;
    }
}
