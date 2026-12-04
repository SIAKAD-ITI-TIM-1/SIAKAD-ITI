<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reading the authority tables (CR-2026-10 Paket A, issue #168): the role list with the matrix
 * each role holds, and the permission catalogue the matrix screen is drawn from.
 *
 * Both endpoints belong to SUPERADMIN alone — an admin who may hand out authority is the one
 * who reads what there is to hand out — so the refused case is asserted next to the allowed one.
 */
class M01RoleReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_reads_every_role_with_the_matrix_it_holds(): void
    {
        $response = $this->as('role_superadmin')->getJson('/api/v1/roles');

        $response->assertStatus(200)
            ->assertJsonCount(8, 'data')
            ->assertJsonPath('meta.totalItems', 8);

        $roles = collect($response->json('data'))->keyBy('name');

        $student = $roles['STUDENT'];
        $this->assertTrue($student['isSystem'], 'STUDENT slug cannot be deleted or renamed');
        $this->assertTrue($student['isPreset'], 'the eight built-ins came with the system');
        $this->assertSame('Mahasiswa', $student['displayName']);
        $this->assertContains(
            ['permissionId' => 'prm_krs_fill', 'dataScope' => 'SELF'],
            $student['permissions'],
        );

        $admin = $roles['ADMIN_PRODI'];
        $this->assertFalse($admin['isSystem'], 'the academic admin only loses its slug by a CR');
        $this->assertContains(
            ['permissionId' => 'prm_audit_logs_view', 'dataScope' => 'UNIVERSITY'],
            $admin['permissions'],
        );

        // SUPERADMIN holds the four authority codes and nothing else.
        $this->assertSame(
            ['prm_rbac_permissions_view', 'prm_rbac_roles_manage', 'prm_rbac_roles_view', 'prm_rbac_users_assign_role'],
            array_column($roles['SUPERADMIN']['permissions'], 'permissionId'),
        );
    }

    public function test_a_role_without_the_authority_code_is_refused(): void
    {
        $this->as('role_admin_prodi')->getJson('/api/v1/roles')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_the_catalogue_is_read_whole_and_grouped_by_prefix(): void
    {
        $response = $this->as('role_superadmin')->getJson('/api/v1/permissions');

        $response->assertStatus(200)
            ->assertJsonCount(101, 'data')
            ->assertJsonPath('meta.totalItems', 101)
            ->assertJsonPath('data.0.group', 'academic_periods')
            ->assertJsonPath('data.0.code', 'academic_periods.update');

        $first = $response->json('data.0');

        $this->assertSame([
            'permissionId', 'code', 'group', 'label', 'description',
        ], array_keys($first));
        $this->assertSame('prm_academic_periods_update', $first['permissionId']);
        $this->assertSame('ACADEMIC_PERIODS · update', $first['label']);
        $this->assertNull($first['description']);

        // Grouped, then alphabetical inside the group: the order the screen paints.
        $groups = array_column($response->json('data'), 'group');
        $sorted = $groups;
        sort($sorted);
        $this->assertSame($sorted, $groups);
    }

    public function test_the_catalogue_is_refused_to_a_role_that_does_not_hold_the_code(): void
    {
        $this->as('role_admin_prodi')->getJson('/api/v1/permissions')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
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
