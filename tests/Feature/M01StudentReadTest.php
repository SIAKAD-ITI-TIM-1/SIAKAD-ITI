<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M01 student records — reading.
 *
 * The list belongs to the staff roles; one record also belongs to the student behind
 * it. The contract filters the academic status with ACTIVE/CUTI/NON_ACTIVE while the
 * database stores AKTIF/CUTI/NON_AKTIF, so the translation is asserted here too.
 */
class M01StudentReadTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    private function tokenForIdentifier(string $identifier): string
    {
        $user = User::where('user_identifier', $identifier)->firstOrFail();

        return $user->createToken('api')->plainTextToken;
    }

    private function tokenFor(string ...$roles): string
    {
        $user = User::factory()->create();

        foreach ($roles as $role) {
            $user->roles()->attach($role);
        }

        return $user->createToken('api')->plainTextToken;
    }

    private function fetch(string $uri, ?string $token = null): TestResponse
    {
        return $token === null
            ? $this->getJson($uri)
            : $this->withHeader('Authorization', "Bearer {$token}")->getJson($uri);
    }

    public function test_an_admin_reads_the_student_list_in_the_contract_shape(): void
    {
        $this->fetch('/api/v1/students', $this->tokenFor('role_admin_prodi'))
            ->assertOk()
            ->assertJsonPath('message', 'List retrieved successfully')
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonPath('data.0.nim', '1153000001')
            ->assertJsonPath('data.0.studentId', 'std_1153000001')
            ->assertJsonPath('data.0.fullName', 'Budi Santoso')
            ->assertJsonPath('data.0.studyProgramId', 'sp_teknik_informatika')
            ->assertJsonPath('data.0.studyProgramName', 'Teknik Informatika')
            ->assertJsonPath('data.0.entryYear', 2025)
            ->assertJsonPath('data.0.curriculumId', 'cur_ti_2025')
            ->assertJsonPath('data.0.status', 'ACTIVE')
            ->assertJsonPath('data.0.advisorLecturerId', null);
    }

    public function test_the_list_filters_by_programme_and_entry_year(): void
    {
        $token = $this->tokenFor('role_admin_prodi');

        $this->fetch('/api/v1/students?studyProgramId=sp_sistem_informasi', $token)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.nim', '1153000002');

        $this->fetch('/api/v1/students?entryYear=2025', $token)
            ->assertJsonPath('meta.totalItems', 2);

        $this->fetch('/api/v1/students?entryYear=2024', $token)
            ->assertJsonPath('meta.totalItems', 0);
    }

    public function test_the_search_matches_nim_and_name(): void
    {
        $token = $this->tokenFor('role_admin_prodi');

        $this->fetch('/api/v1/students?search=11530000', $token)
            ->assertJsonPath('meta.totalItems', 2);

        $this->fetch('/api/v1/students?search=siti', $token)
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.fullName', 'Siti Nurhaliza');
    }

    public function test_the_academic_status_filter_speaks_the_contract_vocabulary(): void
    {
        $token = $this->tokenFor('role_admin_prodi');

        $this->fetch('/api/v1/students?academicStatus=ACTIVE', $token)
            ->assertJsonPath('meta.totalItems', 2);

        // KAMPUS_MERDEKA is not ACTIVE, and the response shows it as its own code.
        DB::table('students')
            ->where('student_id', 'std_1153000002')
            ->update(['student_status' => 'KAMPUS_MERDEKA']);

        $this->fetch('/api/v1/students?academicStatus=ACTIVE', $token)
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.studentId', 'std_1153000001');

        $this->fetch('/api/v1/students', $token)
            ->assertJsonPath('data.1.status', 'KAMPUS_MERDEKA');

        $this->fetch('/api/v1/students?academicStatus=BELUM_ADA', $token)
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'academicStatus');
    }

    public function test_two_values_in_one_filter_return_the_union(): void
    {
        $token = $this->tokenFor('role_admin_prodi');

        // One student moves to entry year 2024, so each single year answers 1 and the
        // pair answers 2: a list that quietly kept only its first value would read 1.
        DB::table('students')
            ->where('student_id', 'std_1153000001')
            ->update(['student_entry_year' => 2024]);

        $this->fetch('/api/v1/students?entryYear=2024,2025', $token)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);

        $this->fetch('/api/v1/students?entryYear=2024', $token)
            ->assertJsonPath('meta.totalItems', 1);

        $this->fetch('/api/v1/students?studyProgramId=sp_teknik_informatika,sp_sistem_informasi', $token)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);

        DB::table('students')
            ->where('student_id', 'std_1153000002')
            ->update(['student_status' => 'CUTI']);

        $this->fetch('/api/v1/students?academicStatus=ACTIVE,CUTI', $token)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);

        $this->fetch('/api/v1/students?academicStatus=ACTIVE', $token)
            ->assertJsonPath('meta.totalItems', 1);
    }

    public function test_a_value_outside_the_set_inside_a_list_names_the_field(): void
    {
        $this->fetch('/api/v1/students?academicStatus=ACTIVE,BELUM_ADA', $this->tokenFor('role_admin_prodi'))
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'academicStatus');
    }

    public function test_the_list_pages(): void
    {
        $this->fetch('/api/v1/students?limit=1&page=2', $this->tokenFor('role_admin_prodi'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.page', 2)
            ->assertJsonPath('meta.limit', 1)
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonPath('meta.totalPages', 2);
    }

    /**
     * SELF narrows the list to the caller's own rows (CR-2026-10 Paket A), the same way it
     * narrows a single-record read: a lecturer with no class assigned teaches nobody, so the
     * list is empty rather than every record.
     */
    public function test_a_lecturer_at_self_reads_the_students_they_teach_only(): void
    {
        $this->fetch('/api/v1/students', $this->tokenFor('role_lecturer'))
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 0);
    }

    /**
     * The advisor here holds a STUDY_PROGRAM code on an assignment that predates the unit
     * requirement, which still reaches every row.
     */
    public function test_an_advisor_without_a_unit_reads_the_list(): void
    {
        $this->fetch('/api/v1/students', $this->tokenFor('role_academic_advisor'))
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);
    }

    public function test_a_student_cannot_read_the_list(): void
    {
        $this->fetch('/api/v1/students', $this->tokenFor('role_student'))
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_a_student_reads_their_own_record_only(): void
    {
        $token = $this->tokenForIdentifier('1153000001');

        $this->fetch('/api/v1/students/std_1153000001', $token)
            ->assertOk()
            ->assertJsonPath('message', 'Data retrieved successfully')
            ->assertJsonPath('data.nim', '1153000001');

        $this->fetch('/api/v1/students/std_1153000002', $token)
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_unknown_record_is_not_found(): void
    {
        $this->fetch('/api/v1/students/std_tidak_ada', $this->tokenFor('role_admin_prodi'))
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_guest_reads_nothing(): void
    {
        $this->fetch('/api/v1/students')->assertStatus(401);
        $this->fetch('/api/v1/students/std_1153000001')->assertStatus(401);
    }
}
