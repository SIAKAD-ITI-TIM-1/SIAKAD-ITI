<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PermissionGate;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * The gate that reads the matrix (CR-2026-10 Paket A, issue #168).
 *
 * `config/permissions.php` no longer authorizes anything: it feeds the two seeders, and
 * every answer comes from `role_user` → `role_permission` → `permissions`. These tests hold
 * that promise in the four ways it can break — a built-in role answering wrongly, a change
 * to the matrix not taking effect until a restart, a custom role unable to be more narrow
 * than the presets, and SUPERADMIN reaching past the `rbac.` boundary into an academic code.
 */
class LPermissionGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_a_built_in_role_answers_from_the_matrix(): void
    {
        $student = $this->userWith('role_student');

        $this->assertTrue(Gate::forUser($student)->allows('krs.fill'));
        $this->assertTrue(Gate::forUser($student)->allows('grades.view'));

        $this->assertFalse(Gate::forUser($student)->allows('grades.publish'));
        $this->assertFalse(Gate::forUser($student)->allows('students.create'));
    }

    public function test_a_permission_taken_from_the_role_stops_working_at_once(): void
    {
        $student = $this->userWith('role_student');

        $this->assertTrue(Gate::forUser($student)->allows('krs.submit'));

        DB::table('role_permission')
            ->where('role_permission_role_id', 'role_student')
            ->where('role_permission_permission_id', 'prm_krs_submit')
            ->delete();

        $this->assertFalse(Gate::forUser($student)->allows('krs.submit'));
        $this->assertNotContains('krs.submit', app(PermissionGate::class)->codesFor($student));
    }

    public function test_a_custom_role_may_hold_one_code_and_nothing_else(): void
    {
        $this->makeCustomRole('role_pengawas', 'PENGAWAS_MUTU', 'prm_curricula_view');

        $user = $this->userWith('role_pengawas');

        $this->assertTrue(Gate::forUser($user)->allows('curricula.view'));
        $this->assertFalse(Gate::forUser($user)->allows('courses.view'));
        $this->assertSame(['curricula.view'], app(PermissionGate::class)->codesFor($user));
    }

    public function test_superadmin_reaches_rbac_but_not_an_academic_permission(): void
    {
        $user = $this->userWith('role_superadmin');

        // Held outright by the seeded matrix.
        $this->assertTrue(Gate::forUser($user)->allows('rbac.roles.manage'));

        // And still answered when the row is gone, because Gate::before is the boundary
        // that lets the role open a code under rbac. that the matrix has not caught up with.
        DB::table('role_permission')
            ->where('role_permission_role_id', 'role_superadmin')
            ->where('role_permission_permission_id', 'prm_rbac_roles_manage')
            ->delete();

        $this->assertTrue(Gate::forUser($user)->allows('rbac.roles.manage'));

        // CR-2026-10 §9 decision 1: grading is not authority arranging.
        $this->assertFalse(Gate::forUser($user)->allows('grades.publish'));
        $this->assertFalse(Gate::forUser($user)->allows('krs.validate'));
    }

    public function test_the_scope_of_a_code_comes_from_the_row_that_grants_it(): void
    {
        $student = $this->userWith('role_student');
        $admin = $this->userWith('role_admin_prodi');
        $baak = $this->userWith('role_baak');

        $matrix = app(PermissionGate::class);

        $this->assertSame('SELF', $matrix->scopeFor($student, 'krs.view'));
        $this->assertSame('STUDY_PROGRAM', $matrix->scopeFor($admin, 'krs.view'));
        $this->assertSame('UNIVERSITY', $matrix->scopeFor($baak, 'letters.view'));
        $this->assertSame('UNIVERSITY', $matrix->scopeFor($admin, 'audit_logs.view'));

        // A code the user does not hold has no scope at all, which is what a caller must
        // treat as "do not read anything" rather than "read everything".
        $this->assertNull($matrix->scopeFor($student, 'grades.publish'));
    }

    public function test_an_ability_that_is_not_a_permission_code_is_left_to_policies(): void
    {
        $user = $this->userWith('role_student');

        $this->assertFalse(Gate::forUser($user)->allows('update-post'));
    }

    public function test_me_answers_from_the_tables_not_from_the_configuration(): void
    {
        $this->makeCustomRole('role_pengawas', 'PENGAWAS_MUTU', 'prm_curricula_view');

        $user = $this->userWith('role_pengawas');

        $response = $this->withHeader('Authorization', 'Bearer '.$user->createToken('api')->plainTextToken)
            ->getJson('/api/v1/auth/me');

        $response->assertStatus(200)
            ->assertJsonPath('data.roles', ['PENGAWAS_MUTU'])
            ->assertJsonPath('data.permissions', ['curricula.view']);
    }

    private function userWith(string $roleId): User
    {
        $user = User::factory()->create();
        $user->roles()->attach($roleId);

        return $user;
    }

    private function makeCustomRole(string $roleId, string $roleName, string $permissionId): void
    {
        DB::table('roles')->insert([
            'role_id' => $roleId,
            'role_name' => $roleName,
            'role_display_name' => 'Pengawas Mutu Akademik',
            'role_is_system' => false,
            'role_is_preset' => false,
        ]);

        DB::table('role_permission')->insert([
            'role_permission_id' => 'rpm_'.$roleId.'_'.$permissionId,
            'role_permission_role_id' => $roleId,
            'role_permission_permission_id' => $permissionId,
            'role_permission_data_scope' => 'UNIVERSITY',
            'role_permission_created_at' => now(),
        ]);
    }
}
