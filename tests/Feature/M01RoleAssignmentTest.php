<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Assigning a role to a user, now that an assignment may name a unit (ERD T06,
 * CR-2026-10 Paket A, issue #168).
 *
 * The matrix in `role_permission` says what a role may do; this says who holds it and
 * where. Two promises are held here: the same role may be held for two study programmes
 * but never twice for the same one — including twice with no programme at all, which is
 * what `nulls not distinct` buys — and an assignment cannot name a unit or an assigner
 * that does not exist.
 */
class M01RoleAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_role_may_be_held_once_per_unit_and_only_once(): void
    {
        $user = $this->userWithNoRole();

        DB::table('units')->insert([
            ['unit_id' => '99001', 'unit_name' => 'Prodi Uji Satu', 'unit_level' => 'PRODI'],
            ['unit_id' => '99002', 'unit_name' => 'Prodi Uji Dua', 'unit_level' => 'PRODI'],
        ]);

        // Two units: allowed, because an admin may hold the same role for two programmes.
        $this->assignRole($user, 'role_admin_prodi', '99001');
        $this->assignRole($user, 'role_admin_prodi', '99002');

        // The same unit twice: refused.
        $this->assertTrue($this->insertRejected(fn () => $this->assignRole($user, 'role_admin_prodi', '99001')));

        // No unit at all, twice: also refused — a plain unique index would have let the
        // second NULL through, and that row would be a duplicate assignment naming nobody.
        $this->assignRole($user, 'role_baak', null);
        $this->assertTrue($this->insertRejected(fn () => $this->assignRole($user, 'role_baak', null)));

        $this->assertSame(3, DB::table('role_user')->where('role_user_user_id', $user)->count());
    }

    public function test_an_assignment_cannot_name_a_unit_or_an_assigner_that_does_not_exist(): void
    {
        $user = $this->userWithNoRole();

        $this->assertTrue($this->insertRejected(fn () => $this->assignRole($user, 'role_baak', '00000')));

        $this->assertTrue($this->insertRejected(fn () => DB::table('role_user')->insert([
            'role_user_user_id' => $user,
            'role_user_role_id' => 'role_baak',
            'role_user_assigned_by' => 'usr_tidak_ada',
        ])));
    }

    public function test_the_assignment_keeps_its_prefixed_key_and_its_stamp(): void
    {
        $user = $this->userWithNoRole();

        $this->assignRole($user, 'role_baak', null);

        $row = DB::table('role_user')->where('role_user_user_id', $user)->first();

        $this->assertStringStartsWith('ru_', $row->role_user_id);
        $this->assertNotNull($row->role_user_created_at);
    }

    private function userWithNoRole(): string
    {
        return User::factory()->create()->user_id;
    }

    private function assignRole(string $userId, string $roleId, ?string $unitId): void
    {
        DB::table('role_user')->insert([
            'role_user_user_id' => $userId,
            'role_user_role_id' => $roleId,
            'role_user_unit_id' => $unitId,
            'role_user_created_at' => now(),
        ]);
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
