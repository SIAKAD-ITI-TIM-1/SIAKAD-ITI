<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The route gate after Paket A (CR-2026-10, issue #168): every route asks for a permission
 * code, and the answer comes from the matrix.
 *
 * Three endpoints stand in for the three shapes the contract has:
 *
 *   GET /students        `students.view`      advisor, lecturer, academic administrator
 *   GET /audit-logs      `audit_logs.view`    the academic administrator alone
 *   GET /study-programs  `study_programs.view` every contract role, and not SUPERADMIN
 *
 * SUPERADMIN appears in the table on purpose. It bypasses only `rbac.` (CR-2026-10 §9
 * decision 1), so a row that answered 200 for it would mean the boundary leaked.
 */
class LPermissionRouteTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Role id => expected status on [students, audit logs, study programmes].
     *
     * @return array<string, array{string, int, int, int}>
     */
    public static function builtInRoles(): array
    {
        return [
            'STUDENT' => ['role_student', 403, 403, 200],
            'LECTURER' => ['role_lecturer', 200, 403, 200],
            'ACADEMIC_ADVISOR' => ['role_academic_advisor', 200, 403, 200],
            'MBKM_ADVISOR' => ['role_mbkm_advisor', 403, 403, 200],
            'ADMIN_PRODI' => ['role_admin_prodi', 200, 200, 200],
            'KAPRODI' => ['role_kaprodi', 403, 403, 200],
            'BAAK' => ['role_baak', 403, 403, 200],
            'SUPERADMIN' => ['role_superadmin', 403, 403, 403],
        ];
    }

    #[DataProvider('builtInRoles')]
    public function test_every_built_in_role_is_answered_from_the_matrix(string $roleId, int $students, int $auditLogs, int $studyPrograms): void
    {
        $token = $this->tokenFor($roleId);

        $this->expectGate($this->fetch($token, '/api/v1/students'), $students);
        $this->expectGate($this->fetch($token, '/api/v1/audit-logs'), $auditLogs);
        $this->expectGate($this->fetch($token, '/api/v1/study-programs'), $studyPrograms);
    }

    public function test_a_custom_role_opens_only_the_code_it_was_given(): void
    {
        DB::table('roles')->insert([
            'role_id' => 'role_pengawas',
            'role_name' => 'PENGAWAS_MUTU',
            'role_display_name' => 'Pengawas Mutu Akademik',
            'role_is_system' => false,
            'role_is_preset' => false,
        ]);

        DB::table('role_permission')->insert([
            'role_permission_id' => 'rpm_pengawas_students_view',
            'role_permission_role_id' => 'role_pengawas',
            'role_permission_permission_id' => 'prm_students_view',
            'role_permission_data_scope' => 'STUDY_PROGRAM',
            'role_permission_created_at' => now(),
        ]);

        $token = $this->tokenFor('role_pengawas');

        $this->expectGate($this->fetch($token, '/api/v1/students'), 200);
        $this->expectGate($this->fetch($token, '/api/v1/audit-logs'), 403);
        $this->expectGate($this->fetch($token, '/api/v1/study-programs'), 403);
    }

    public function test_a_permission_taken_away_stops_the_endpoint_at_once(): void
    {
        $token = $this->tokenFor('role_admin_prodi');

        $this->expectGate($this->fetch($token, '/api/v1/audit-logs'), 200);

        DB::table('role_permission')
            ->where('role_permission_role_id', 'role_admin_prodi')
            ->where('role_permission_permission_id', 'prm_audit_logs_view')
            ->delete();

        $this->expectGate($this->fetch($token, '/api/v1/audit-logs'), 403);
    }

    public function test_superadmin_still_needs_an_academic_permission_but_may_manage_authority(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach('role_superadmin');
        $token = $this->plainToken($user);

        // No rbac endpoint exists yet (they arrive with the six paths), so the boundary is
        // proved on the gate itself here and on the routes above for the academic codes.
        $this->assertTrue($user->can('rbac.roles.manage'));
        $this->assertFalse($user->can('grades.publish'));
        $this->assertFalse($user->can('audit_logs.view'));

        $this->expectGate($this->fetch($token, '/api/v1/audit-logs'), 403);
    }

    public function test_a_signed_in_user_without_a_role_is_refused_not_treated_as_a_guest(): void
    {
        $user = User::factory()->create();

        $this->expectGate($this->fetch($this->plainToken($user), '/api/v1/study-programs'), 403);
    }

    public function test_a_guest_is_unauthorized_with_the_contract_error_type(): void
    {
        $this->getJson('/api/v1/students')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    private function expectGate(TestResponse $response, int $status): void
    {
        $response->assertStatus($status);

        if ($status === 403) {
            $response->assertJsonPath('error.type', 'FORBIDDEN_ACCESS')
                ->assertJsonPath('message', 'Role tidak berhak atas data atau aksi ini');
        }
    }

    private function tokenFor(string $roleId): string
    {
        $user = User::factory()->create();
        $user->roles()->attach($roleId);

        return $this->plainToken($user);
    }

    private function plainToken(User $user): string
    {
        return $user->createToken('api')->plainTextToken;
    }

    private function fetch(string $token, string $path): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")->getJson($path);
    }
}
