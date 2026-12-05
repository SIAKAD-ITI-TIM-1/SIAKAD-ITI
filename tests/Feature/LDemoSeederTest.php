<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The demo accounts are part of the product: they are what the team signs in with on staging
 * and what the marker sees during a demo. Three of the six pull requests merged before this
 * test existed were fixes to this seeder — a re-run that duplicated a role assignment, a row
 * written before the assignment carried a unit, and an assignment that reached every programme
 * while looking narrowed. Each one would have been caught here instead of on staging.
 *
 * The password is never written into the repository: the test uses DEMO_SEED_PASSWORD when the
 * environment provides one and otherwise generates a throwaway value, because hashing any string
 * is enough to prove the account can be opened.
 */
class LDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    /** The seven contract roles. Every one of them must be reachable with a demo account. */
    private const ROLES = [
        'role_student',
        'role_lecturer',
        'role_academic_advisor',
        'role_admin_prodi',
        'role_baak',
        'role_kaprodi',
        'role_mbkm_advisor',
    ];

    /**
     * Roles whose codes reach a study programme. Their assignment has to name the unit, because
     * that unit is what narrows every list the account reads.
     */
    private const PROGRAMME_ROLES = [
        'role_academic_advisor',
        'role_admin_prodi',
        'role_kaprodi',
        'role_mbkm_advisor',
    ];

    private const IDENTIFIERS = [
        '1153000001',
        '1153000002',
        '0415088501',
        '9000000001',
        '9000000002',
        '9000000003',
        '9000000004',
    ];

    private string $password;

    private ?string $previousPassword;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousPassword = $_SERVER['DEMO_SEED_PASSWORD'] ?? null;
        $this->password = (string) ($_SERVER['DEMO_SEED_PASSWORD'] ?? '') ?: bin2hex(random_bytes(16));
    }

    protected function tearDown(): void
    {
        if ($this->previousPassword === null) {
            unset($_SERVER['DEMO_SEED_PASSWORD']);
        } else {
            $_SERVER['DEMO_SEED_PASSWORD'] = $this->previousPassword;
        }

        parent::tearDown();
    }

    public function test_a_fresh_seed_creates_one_usable_account_per_contract_role(): void
    {
        $this->seedFromScratch();

        $this->assertSame(
            count(self::IDENTIFIERS),
            DB::table('users')->whereIn('user_identifier', self::IDENTIFIERS)->count(),
            'The demo seeder did not write one account per identifier.',
        );

        foreach (self::ROLES as $role) {
            $this->assertGreaterThan(
                0,
                DB::table('role_user')->where('role_user_role_id', $role)->count(),
                "No demo account holds {$role}, so that role cannot be shown in staging.",
            );
        }

        $student = DB::table('users')->where('user_identifier', '1153000001')->first();

        $this->assertNotNull($student, 'The demo student is missing.');
        $this->assertSame('Budi Santoso', $student->user_full_name);
        $this->assertTrue(
            Hash::check($this->password, $student->user_password_hash),
            'The seeded password does not open the account it was written for.',
        );
        $this->assertSame(1, DB::table('students')->where('student_id', 'std_1153000001')->count(),
            'The demo student has no student row, so the student endpoints cannot sign them in.');
        $this->assertSame(1, DB::table('lecturers')->where('lecturer_id', 'lec_0415088501')->count(),
            'The demo lecturer has no lecturer row.');
    }

    public function test_every_programme_bound_role_names_the_programme_it_is_held_for(): void
    {
        $this->seedFromScratch();

        foreach (self::PROGRAMME_ROLES as $role) {
            $this->assertSame(
                0,
                DB::table('role_user')->where('role_user_role_id', $role)->whereNull('role_user_unit_id')->count(),
                "A {$role} assignment carries no unit, which means it reaches every programme.",
            );
        }
    }

    public function test_seeding_twice_leaves_the_same_rows(): void
    {
        $this->seedFromScratch();

        $users = DB::table('users')->count();
        $assignments = DB::table('role_user')->count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($users, DB::table('users')->count(), 'A second seed added users.');
        $this->assertSame($assignments, DB::table('role_user')->count(), 'A second seed added role assignments.');

        $doubled = DB::table('role_user')
            ->select('role_user_user_id', 'role_user_role_id')
            ->groupBy('role_user_user_id', 'role_user_role_id')
            ->havingRaw('count(*) > 1')
            ->get();

        $this->assertCount(0, $doubled, 'A second seed doubled a role assignment for the same unit.');
    }

    public function test_an_empty_password_writes_no_demo_account(): void
    {
        $_SERVER['DEMO_SEED_PASSWORD'] = '';

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(
            0,
            DB::table('users')->whereIn('user_identifier', self::IDENTIFIERS)->count(),
            'A demo account was written without a password to sign in with.',
        );
    }

    private function seedFromScratch(): void
    {
        $_SERVER['DEMO_SEED_PASSWORD'] = $this->password;

        $this->seed(DatabaseSeeder::class);
    }
}
