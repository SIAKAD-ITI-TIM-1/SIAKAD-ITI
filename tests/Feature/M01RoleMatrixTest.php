<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Replacing a role's matrix (CR-2026-10 Paket A, issue #168).
 *
 * The body is the whole matrix, so the second call has to remove what the first one added and
 * the catalogue keeps no leftovers. The last test is the one that matters most: the endpoint
 * that asked for a code starts answering it, and stops again when the code is taken away —
 * proved on a real route through the gate, not on the table.
 */
class M01RoleMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_matrix_of_a_role_is_replaced_in_one_call(): void
    {
        $roleId = $this->customRole();

        $response = $this->as('role_superadmin')->putJson("/api/v1/roles/{$roleId}/permissions", [
            'items' => [
                ['permissionId' => 'prm_curricula_view', 'dataScope' => 'UNIVERSITY'],
                ['permissionId' => 'prm_courses_view', 'dataScope' => 'STUDY_PROGRAM'],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.roleId', $roleId)
            ->assertJsonCount(2, 'data.items');

        $this->assertSame(2, DB::table('role_permission')->where('role_permission_role_id', $roleId)->count());
    }

    public function test_a_second_call_removes_what_is_no_longer_listed(): void
    {
        $roleId = $this->customRole();

        $this->as('role_superadmin')->putJson("/api/v1/roles/{$roleId}/permissions", [
            'items' => [
                ['permissionId' => 'prm_curricula_view', 'dataScope' => 'UNIVERSITY'],
                ['permissionId' => 'prm_courses_view', 'dataScope' => 'STUDY_PROGRAM'],
            ],
        ])->assertStatus(200);

        $this->as('role_superadmin')->putJson("/api/v1/roles/{$roleId}/permissions", [
            'items' => [
                ['permissionId' => 'prm_courses_view', 'dataScope' => 'SELF'],
            ],
        ])->assertStatus(200)->assertJsonCount(1, 'data.items');

        $rows = DB::table('role_permission')->where('role_permission_role_id', $roleId)->get();

        $this->assertCount(1, $rows);
        $this->assertSame('prm_courses_view', $rows[0]->role_permission_permission_id);
        $this->assertSame('SELF', $rows[0]->role_permission_data_scope);
    }

    public function test_a_code_the_catalogue_does_not_have_is_refused_on_its_field(): void
    {
        $roleId = $this->customRole();

        $this->as('role_superadmin')->putJson("/api/v1/roles/{$roleId}/permissions", [
            'items' => [['permissionId' => 'prm_tidak_ada', 'dataScope' => 'SELF']],
        ])->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'items.0.permissionId');
    }

    public function test_a_scope_outside_the_four_is_refused(): void
    {
        $roleId = $this->customRole();

        $this->as('role_superadmin')->putJson("/api/v1/roles/{$roleId}/permissions", [
            'items' => [['permissionId' => 'prm_curricula_view', 'dataScope' => 'GLOBAL']],
        ])->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'items.0.dataScope');
    }

    public function test_the_same_code_twice_in_one_body_is_refused(): void
    {
        $roleId = $this->customRole();

        $this->as('role_superadmin')->putJson("/api/v1/roles/{$roleId}/permissions", [
            'items' => [
                ['permissionId' => 'prm_curricula_view', 'dataScope' => 'SELF'],
                ['permissionId' => 'prm_curricula_view', 'dataScope' => 'UNIVERSITY'],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'items.0.permissionId');
    }

    public function test_a_role_that_does_not_exist_answers_404(): void
    {
        $this->as('role_superadmin')->putJson('/api/v1/roles/role_tidak_ada/permissions', [
            'items' => [['permissionId' => 'prm_curricula_view', 'dataScope' => 'SELF']],
        ])->assertStatus(404)->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_the_route_that_asked_for_the_code_starts_answering_it(): void
    {
        $roleId = $this->customRole();

        $user = User::factory()->create();
        $user->roles()->attach($roleId);
        $token = $user->createToken('api')->plainTextToken;

        $this->usingToken($token)->getJson('/api/v1/curricula')->assertStatus(403);

        $this->as('role_superadmin')->putJson("/api/v1/roles/{$roleId}/permissions", [
            'items' => [['permissionId' => 'prm_curricula_view', 'dataScope' => 'UNIVERSITY']],
        ])->assertStatus(200);

        $this->usingToken($token)->getJson('/api/v1/curricula')->assertStatus(200);

        $this->as('role_superadmin')->putJson("/api/v1/roles/{$roleId}/permissions", ['items' => []])
            ->assertStatus(200);

        $this->usingToken($token)->getJson('/api/v1/curricula')->assertStatus(403);
    }

    public function test_both_matrices_are_kept_in_the_audit_row(): void
    {
        $roleId = $this->customRole();

        $this->as('role_superadmin')->putJson("/api/v1/roles/{$roleId}/permissions", [
            'items' => [['permissionId' => 'prm_curricula_view', 'dataScope' => 'SELF']],
        ])->assertStatus(200);

        $this->as('role_superadmin')->putJson("/api/v1/roles/{$roleId}/permissions", [
            'items' => [['permissionId' => 'prm_curricula_view', 'dataScope' => 'UNIVERSITY']],
        ])->assertStatus(200);

        $rows = DB::table('audit_logs')->where('audit_log_action', 'role.matrix_updated')->get();

        $this->assertCount(2, $rows, 'one row per call, not one per permission');
        $this->assertSame([$roleId], $rows->pluck('audit_log_entity_id')->unique()->values()->all());

        // Both transitions are kept, so the row from the second call still says what the role
        // held before it: an empty matrix, then SELF, then UNIVERSITY.
        $transitions = $rows
            ->map(fn (object $row): array => json_decode($row->audit_log_changes, true)['details'])
            ->all();

        $this->assertContains(['before' => [], 'after' => [['permissionId' => 'prm_curricula_view', 'dataScope' => 'SELF']]], $transitions);
        $this->assertContains([
            'before' => [['permissionId' => 'prm_curricula_view', 'dataScope' => 'SELF']],
            'after' => [['permissionId' => 'prm_curricula_view', 'dataScope' => 'UNIVERSITY']],
        ], $transitions);
    }

    public function test_a_role_without_the_manage_code_cannot_replace_a_matrix(): void
    {
        $roleId = $this->customRole();

        $this->as('role_admin_prodi')->putJson("/api/v1/roles/{$roleId}/permissions", [
            'items' => [['permissionId' => 'prm_curricula_view', 'dataScope' => 'UNIVERSITY']],
        ])->assertStatus(403);
    }

    private function customRole(): string
    {
        return $this->as('role_superadmin')->postJson('/api/v1/roles', [
            'name' => 'PENGAWAS_MUTU',
            'displayName' => 'Pengawas Mutu',
        ])->json('data.roleId');
    }

    private function as(string $roleId): static
    {
        $user = User::factory()->create();
        $user->roles()->attach($roleId);

        return $this->usingToken($user->createToken('api')->plainTextToken);
    }

    /**
     * A fresh guard for every token: the request guard caches the user it resolved, so a test
     * that talks as an administrator and then as somebody else would keep answering as the
     * administrator without this.
     */
    private function usingToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }
}
