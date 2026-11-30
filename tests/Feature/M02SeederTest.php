<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The seeders behind US-T1-005: master data first, then one demo account per
 * contract role. Both must survive being run twice and must respect the role
 * enum the M01 migration fixes.
 */
class M02SeederTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private const SEEDED_TABLES = [
        'units',
        'study_programs',
        'curricula',
        'academic_periods',
        'users',
        'role_user',
        'students',
        'lecturers',
    ];

    private function seedDemoIdentities(string $password = self::DEMO_PASSWORD): void
    {
        (new DemoIdentitySeeder($password))->run();
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $counts = [];

        foreach (self::SEEDED_TABLES as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }

    public function test_the_master_data_seeder_can_be_run_twice_without_adding_rows(): void
    {
        $this->seed(MasterDataSeeder::class);
        $first = $this->rowCounts();

        $this->seed(MasterDataSeeder::class);

        $this->assertSame($first, $this->rowCounts());
        $this->assertSame(5, $first['units']);
        $this->assertSame(3, $first['study_programs']);
        $this->assertSame(3, $first['curricula']);
        $this->assertSame(2, $first['academic_periods']);
    }

    public function test_the_master_data_names_one_active_period_and_three_programmes(): void
    {
        $this->seed(MasterDataSeeder::class);

        $active = DB::table('academic_periods')->where('academic_period_is_active', true)->get();
        $this->assertCount(1, $active);
        $this->assertSame('prd_20261', $active->first()->academic_period_id);
        $this->assertSame('2026/2027 Ganjil', $active->first()->academic_period_name);
        $this->assertTrue((bool) $active->first()->academic_period_is_krs_phase);

        $programmes = DB::table('study_programs')->orderBy('study_program_id')->pluck('study_program_name')->all();
        $this->assertSame(['Sistem Informasi', 'Teknik Elektro', 'Teknik Informatika'], $programmes);

        // Every programme hangs off a unit, every curriculum off a programme.
        $this->assertSame(3, DB::table('study_programs')
            ->join('units', 'units.unit_id', '=', 'study_programs.study_program_unit_id')
            ->count());
        $this->assertSame(3, DB::table('curricula')
            ->join('study_programs', 'study_programs.study_program_id', '=', 'curricula.curriculum_study_program_id')
            ->count());
    }

    public function test_the_demo_accounts_are_skipped_when_the_password_is_empty(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seedDemoIdentities('');

        $this->assertSame(0, User::count());
        $this->assertSame(0, DB::table('students')->count());
        $this->assertSame(0, DB::table('lecturers')->count());
    }

    public function test_the_demo_accounts_cover_every_contract_role(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seedDemoIdentities();

        $this->assertSame(7, User::count());
        $this->assertSame([
            'role_academic_advisor',
            'role_admin_academic',
            'role_baak',
            'role_kaprodi',
            'role_lecturer',
            'role_mbkm_advisor',
            'role_student',
        ], DB::table('role_user')->distinct()->pluck('role_user_role_id')->sort()->values()->all());

        $lecturer = User::where('user_identifier', '0415088501')->firstOrFail();
        $this->assertTrue(Hash::check(self::DEMO_PASSWORD, $lecturer->user_password_hash));
        $this->assertSame(2, $lecturer->roles()->count());

        $student = User::where('user_identifier', '1153000001')->firstOrFail();
        $profile = DB::table('students')->where('student_user_id', $student->user_id)->first();
        $this->assertSame('sp_teknik_informatika', $profile->student_study_program_id);
        $this->assertSame('cur_ti_2025', $profile->student_curriculum_id);

        $this->assertSame(1, DB::table('lecturers')->where('lecturer_nidn', '0415088501')->count());
    }

    public function test_a_demo_student_can_sign_in_through_the_api(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seedDemoIdentities();

        $this->postJson('/api/v1/auth/login', [
            'username' => '1153000001',
            'password' => self::DEMO_PASSWORD,
        ])
            ->assertOk()
            ->assertJsonPath('data.user.identifier', '1153000001')
            ->assertJsonPath('data.user.roles', ['STUDENT']);
    }

    public function test_running_every_seeder_twice_keeps_the_row_counts(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seedDemoIdentities();
        $first = $this->rowCounts();

        $this->seed(MasterDataSeeder::class);
        $this->seedDemoIdentities();

        $this->assertSame($first, $this->rowCounts());
        $this->assertSame(7, $first['users']);
        $this->assertSame(8, $first['role_user']);
        $this->assertSame(2, $first['students']);
        $this->assertSame(1, $first['lecturers']);
    }

    public function test_seeding_an_empty_database_stays_well_under_five_minutes(): void
    {
        $started = microtime(true);

        $this->seed(MasterDataSeeder::class);
        $this->seedDemoIdentities();

        $this->assertLessThan(300, microtime(true) - $started);
    }
}
