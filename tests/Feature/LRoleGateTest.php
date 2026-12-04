<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The role gate that sits on every route in front of a controller: `role:...`.
 *
 * The route files say who may pass. This file checks the three things those files
 * cannot prove by themselves (FR-002, SRS 3.2, task T-09):
 *
 *   1. the gate answers each of the seven contract roles the way the route says,
 *   2. a request without the right role gets 403 with FORBIDDEN_ACCESS,
 *   3. the role is read from the database on every request, so a role handed out
 *      or taken away after login applies at once, on the same token.
 *
 * Three endpoints stand in for the three shapes of the gate:
 *
 *   GET /students        staff only: ADMIN_PRODI, LECTURER, ACADEMIC_ADVISOR
 *   GET /audit-logs      ADMIN_PRODI alone
 *   GET /study-programs  all seven roles may read
 */
class LRoleGateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Role id => expected status on [students, audit logs, study programmes].
     *
     * @return array<string, array{string, int, int, int}>
     */
    public static function contractRoles(): array
    {
        return [
            'STUDENT' => ['role_student', 403, 403, 200],
            'LECTURER' => ['role_lecturer', 200, 403, 200],
            'ACADEMIC_ADVISOR' => ['role_academic_advisor', 200, 403, 200],
            'MBKM_ADVISOR' => ['role_mbkm_advisor', 403, 403, 200],
            'ADMIN_PRODI' => ['role_admin_prodi', 200, 200, 200],
            'KAPRODI' => ['role_kaprodi', 403, 403, 200],
            'BAAK' => ['role_baak', 403, 403, 200],
        ];
    }

    #[DataProvider('contractRoles')]
    public function test_the_gate_answers_every_contract_role(string $roleId, int $students, int $auditLogs, int $studyPrograms): void
    {
        $token = $this->tokenFor($roleId);

        $this->expectGate($this->fetch($token, '/api/v1/students'), $students);
        $this->expectGate($this->fetch($token, '/api/v1/audit-logs'), $auditLogs);
        $this->expectGate($this->fetch($token, '/api/v1/study-programs'), $studyPrograms);
    }

    public function test_the_database_holds_exactly_the_eight_built_in_roles(): void
    {
        $this->assertSame([
            'ACADEMIC_ADVISOR',
            'ADMIN_PRODI',
            'BAAK',
            'KAPRODI',
            'LECTURER',
            'MBKM_ADVISOR',
            'STUDENT',
            'SUPERADMIN',
        ], DB::table('roles')->orderBy('role_name')->pluck('role_name')->all());
    }

    public function test_a_signed_in_user_without_a_role_is_refused_not_treated_as_a_guest(): void
    {
        $user = User::factory()->create();

        $this->expectGate($this->fetch($this->plainToken($user), '/api/v1/study-programs'), 403);
    }

    public function test_a_role_granted_after_the_token_was_issued_applies_at_once(): void
    {
        $user = User::factory()->create();
        $token = $this->plainToken($user);

        $this->expectGate($this->fetch($token, '/api/v1/audit-logs'), 403);

        $user->roles()->attach('role_admin_prodi');

        $this->expectGate($this->fetch($token, '/api/v1/audit-logs'), 200);
    }

    public function test_a_role_taken_away_after_the_token_was_issued_stops_working_at_once(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach('role_admin_prodi');
        $token = $this->plainToken($user);

        $this->expectGate($this->fetch($token, '/api/v1/audit-logs'), 200);

        $user->roles()->detach('role_admin_prodi');

        $this->expectGate($this->fetch($token, '/api/v1/audit-logs'), 403);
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
            $response->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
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
