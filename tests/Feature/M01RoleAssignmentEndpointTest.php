<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Handing out and revoking roles (CR-2026-10 Paket A, issue #168).
 *
 * The unit is the whole point: a role whose codes reach a study programme needs one, a role whose
 * codes only reach the holder's own rows must not carry one, and a role may be held for two
 * programmes but never twice for the same one. Each refusal names the field to fix, and the audit
 * trail keeps who handed it out.
 */
class M01RoleAssignmentEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('units')->insert([
            ['unit_id' => '99001', 'unit_name' => 'Prodi Uji Satu', 'unit_level' => 'PRODI'],
            ['unit_id' => '99002', 'unit_name' => 'Prodi Uji Dua', 'unit_level' => 'PRODI'],
            ['unit_id' => '99101', 'unit_name' => 'Fakultas Uji', 'unit_level' => 'FAKULTAS'],
        ]);
    }

    public function test_the_assignments_of_a_user_are_listed_with_their_unit(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach('role_student');
        $user->roles()->attach('role_kaprodi', ['role_user_unit_id' => '99001']);

        $response = $this->as('role_superadmin')->getJson("/api/v1/users/{$user->user_id}/roles");

        $response->assertStatus(200)->assertJsonCount(2, 'data')->assertJsonPath('meta.totalItems', 2);

        $byRole = collect($response->json('data'))->keyBy('roleName');

        $this->assertNull($byRole['STUDENT']['unitId']);
        $this->assertSame('99001', $byRole['KAPRODI']['unitId']);
        $this->assertSame($user->user_id, $byRole['KAPRODI']['userId']);
        $this->assertStringStartsWith('ru_', $byRole['KAPRODI']['roleUserId']);
    }

    public function test_a_programme_role_is_refused_without_a_unit(): void
    {
        $user = User::factory()->create();

        $this->as('role_superadmin')->postJson("/api/v1/users/{$user->user_id}/roles", [
            'roleId' => 'role_kaprodi',
        ])->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'unitId');
    }

    public function test_a_programme_role_is_assigned_for_one_prodi(): void
    {
        $user = User::factory()->create();

        $response = $this->as('role_superadmin')->postJson("/api/v1/users/{$user->user_id}/roles", [
            'roleId' => 'role_kaprodi',
            'unitId' => '99001',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.roleId', 'role_kaprodi')
            ->assertJsonPath('data.roleName', 'KAPRODI')
            ->assertJsonPath('data.unitId', '99001');

        $this->assertNotNull($response->json('data.assignedBy'));
    }

    public function test_a_unit_of_the_wrong_level_is_refused(): void
    {
        $user = User::factory()->create();

        $this->as('role_superadmin')->postJson("/api/v1/users/{$user->user_id}/roles", [
            'roleId' => 'role_kaprodi',
            'unitId' => '99101',
        ])->assertStatus(422)->assertJsonPath('error.details.0.field', 'unitId');
    }

    public function test_a_role_that_only_reaches_its_holder_refuses_a_unit(): void
    {
        $user = User::factory()->create();

        $this->as('role_superadmin')->postJson("/api/v1/users/{$user->user_id}/roles", [
            'roleId' => 'role_student',
            'unitId' => '99001',
        ])->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'unitId')
            ->assertJsonPath('error.details.0.message', 'Role ini hanya menyentuh data pemegangnya, unitId harus kosong');
    }

    public function test_a_holder_scoped_role_is_assigned_without_a_unit(): void
    {
        $user = User::factory()->create();

        $this->as('role_superadmin')->postJson("/api/v1/users/{$user->user_id}/roles", [
            'roleId' => 'role_student',
        ])->assertStatus(201)->assertJsonPath('data.unitId', null);
    }

    public function test_the_same_role_twice_on_one_unit_is_refused(): void
    {
        $user = User::factory()->create();

        $body = ['roleId' => 'role_kaprodi', 'unitId' => '99001'];

        $this->as('role_superadmin')->postJson("/api/v1/users/{$user->user_id}/roles", $body)->assertStatus(201);

        $this->as('role_superadmin')->postJson("/api/v1/users/{$user->user_id}/roles", $body)
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'roleId');

        // A second programme is a second assignment, not a duplicate.
        $this->as('role_superadmin')->postJson("/api/v1/users/{$user->user_id}/roles", [
            'roleId' => 'role_kaprodi',
            'unitId' => '99002',
        ])->assertStatus(201);
    }

    public function test_an_unknown_user_is_a_404_and_an_unknown_role_a_422(): void
    {
        $this->as('role_superadmin')->getJson('/api/v1/users/usr_tidak_ada/roles')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');

        $user = User::factory()->create();

        $this->as('role_superadmin')->postJson("/api/v1/users/{$user->user_id}/roles", [
            'roleId' => 'role_tidak_ada',
        ])->assertStatus(422)->assertJsonPath('error.details.0.field', 'roleId');
    }

    public function test_a_role_is_revoked_by_its_own_assignment_id(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach('role_kaprodi', ['role_user_unit_id' => '99001']);
        $user->roles()->attach('role_kaprodi', ['role_user_unit_id' => '99002']);

        $first = DB::table('role_user')
            ->where('role_user_user_id', $user->user_id)
            ->where('role_user_unit_id', '99001')
            ->value('role_user_id');

        $this->as('role_superadmin')
            ->deleteJson("/api/v1/users/{$user->user_id}/roles/{$first}")
            ->assertStatus(204);

        $this->assertSame(1, DB::table('role_user')->where('role_user_user_id', $user->user_id)->count());

        // Revoking the same row twice is not a silent success.
        $this->as('role_superadmin')
            ->deleteJson("/api/v1/users/{$user->user_id}/roles/{$first}")
            ->assertStatus(404);
    }

    public function test_assigning_and_revoking_leave_one_audit_row_each(): void
    {
        $user = User::factory()->create();

        $roleUserId = $this->as('role_superadmin')->postJson("/api/v1/users/{$user->user_id}/roles", [
            'roleId' => 'role_kaprodi',
            'unitId' => '99001',
        ])->json('data.roleUserId');

        $this->as('role_superadmin')
            ->deleteJson("/api/v1/users/{$user->user_id}/roles/{$roleUserId}")
            ->assertStatus(204);

        $assigned = DB::table('audit_logs')->where('audit_log_action', 'role_user.assigned')->first();
        $revoked = DB::table('audit_logs')->where('audit_log_action', 'role_user.revoked')->first();

        $this->assertSame($user->user_id, $assigned->audit_log_entity_id);
        $this->assertSame('99001', json_decode($assigned->audit_log_changes, true)['details']['after']['unitId']);

        $this->assertSame('role_kaprodi', json_decode($revoked->audit_log_changes, true)['details']['before']['roleId']);
        $this->assertSame('99001', json_decode($revoked->audit_log_changes, true)['details']['before']['unitId']);
    }

    public function test_a_role_without_the_assign_code_cannot_hand_out_roles(): void
    {
        $user = User::factory()->create();

        $this->as('role_admin_prodi')->postJson("/api/v1/users/{$user->user_id}/roles", [
            'roleId' => 'role_student',
        ])->assertStatus(403)->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    private function as(string $roleId): static
    {
        $user = User::factory()->create();
        $user->roles()->attach($roleId);

        // The request guard caches the user it resolved, so a test that talks as two accounts
        // has to drop the guards or the second request keeps answering as the first.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$user->createToken('api')->plainTextToken);
    }
}
