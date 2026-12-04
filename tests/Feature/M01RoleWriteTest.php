<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Changing the role list (CR-2026-10 Paket A, issue #168).
 *
 * Three promises: a role an admin creates starts empty and free of the system flag; a system role
 * cannot be deleted and a role somebody still holds cannot either; and every change leaves one
 * audit row carrying the value before and after, which is what makes authority answerable later.
 */
class M01RoleWriteTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_creates_a_role_that_starts_with_an_empty_matrix(): void
    {
        $response = $this->as('role_superadmin')->postJson('/api/v1/roles', [
            'name' => 'PENGAWAS_MUTU',
            'displayName' => 'Pengawas Mutu Akademik',
            'description' => 'Membaca kurikulum untuk audit internal.',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'PENGAWAS_MUTU')
            ->assertJsonPath('data.displayName', 'Pengawas Mutu Akademik')
            ->assertJsonPath('data.isSystem', false)
            ->assertJsonPath('data.isPreset', false)
            ->assertJsonPath('data.permissions', []);

        $this->assertStringStartsWith('role_', $response->json('data.roleId'));
        $this->assertSame(9, DB::table('roles')->count());
    }

    public function test_a_name_already_taken_is_refused_on_the_name_field(): void
    {
        $this->as('role_superadmin')->postJson('/api/v1/roles', [
            'name' => 'pengawas_mutu',
            'displayName' => 'Pengawas Mutu',
        ])->assertStatus(201);

        $this->as('role_superadmin')->postJson('/api/v1/roles', [
            'name' => 'PENGAWAS_MUTU',
            'displayName' => 'Pengawas Mutu Lain',
        ])->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'name');
    }

    public function test_a_preset_role_can_be_renamed_without_moving_its_slug(): void
    {
        $response = $this->as('role_superadmin')
            ->putJson('/api/v1/roles/role_kaprodi', ['displayName' => 'Ketua Program Studi (Kaprodi)']);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'KAPRODI')
            ->assertJsonPath('data.displayName', 'Ketua Program Studi (Kaprodi)');

        // The matrix is untouched by a rename: it still holds what it held.
        $this->assertNotEmpty($response->json('data.permissions'));
    }

    public function test_renaming_a_role_that_does_not_exist_answers_404(): void
    {
        $this->as('role_superadmin')
            ->putJson('/api/v1/roles/role_tidak_ada', ['displayName' => 'Apa Saja'])
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_role_nobody_holds_is_deleted_with_its_matrix(): void
    {
        $created = $this->as('role_superadmin')->postJson('/api/v1/roles', [
            'name' => 'PENGAWAS_MUTU',
            'displayName' => 'Pengawas Mutu',
        ])->json('data.roleId');

        DB::table('role_permission')->insert([
            'role_permission_id' => 'rpm_pengawas_curricula_view',
            'role_permission_role_id' => $created,
            'role_permission_permission_id' => 'prm_curricula_view',
            'role_permission_data_scope' => 'UNIVERSITY',
        ]);

        $this->as('role_superadmin')->deleteJson('/api/v1/roles/'.$created)->assertStatus(204);

        $this->assertNull(DB::table('roles')->where('role_id', $created)->first());
        $this->assertSame(0, DB::table('role_permission')->where('role_permission_role_id', $created)->count());
    }

    public function test_a_system_role_cannot_be_deleted(): void
    {
        $this->as('role_superadmin')->deleteJson('/api/v1/roles/role_student')
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'roleId');

        $this->assertNotNull(DB::table('roles')->where('role_id', 'role_student')->first());
    }

    public function test_a_role_somebody_still_holds_cannot_be_deleted(): void
    {
        $roleId = $this->as('role_superadmin')->postJson('/api/v1/roles', [
            'name' => 'PENGAWAS_MUTU',
            'displayName' => 'Pengawas Mutu',
        ])->json('data.roleId');

        $holder = User::factory()->create();
        $holder->roles()->attach($roleId);

        $this->as('role_superadmin')->deleteJson('/api/v1/roles/'.$roleId)
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.message', 'Role masih dipegang pengguna, cabut penugasannya dulu');

        $this->assertNotNull(DB::table('roles')->where('role_id', $roleId)->first());
    }

    public function test_every_change_leaves_one_audit_row_with_the_value_before_and_after(): void
    {
        $created = $this->as('role_superadmin')->postJson('/api/v1/roles', [
            'name' => 'PENGAWAS_MUTU',
            'displayName' => 'Pengawas Mutu',
        ])->json('data.roleId');

        $this->as('role_superadmin')->putJson('/api/v1/roles/'.$created, ['displayName' => 'Pengawas Mutu Akademik']);
        $this->as('role_superadmin')->deleteJson('/api/v1/roles/'.$created)->assertStatus(204);

        $rows = DB::table('audit_logs')
            ->whereIn('audit_log_action', ['role.created', 'role.updated', 'role.deleted'])
            ->orderBy('audit_log_created_at')
            ->get();

        $this->assertSame(['role.created', 'role.updated', 'role.deleted'], $rows->pluck('audit_log_action')->all());
        $this->assertSame($created, $rows[0]->audit_log_entity_id);

        $updated = json_decode($rows[1]->audit_log_changes, true)['details'];
        $this->assertSame('Pengawas Mutu', $updated['before']['displayName']);
        $this->assertSame('Pengawas Mutu Akademik', $updated['after']['displayName']);

        $deleted = json_decode($rows[2]->audit_log_changes, true)['details'];
        $this->assertSame('Pengawas Mutu Akademik', $deleted['before']['displayName']);
    }

    public function test_a_role_without_the_manage_code_cannot_write(): void
    {
        $this->as('role_admin_prodi')->postJson('/api/v1/roles', [
            'name' => 'PENYUSUP',
            'displayName' => 'Penyusup',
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
