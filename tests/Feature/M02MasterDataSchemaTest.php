<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The M02 migration creates units, study programmes, curricula, lecturers,
 * students, and academic periods. These tests hold the constraints that the
 * ERD section 7 makes the database responsible for.
 */
class M02MasterDataSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function unit(string $id = '55201'): void
    {
        DB::table('units')->insert([
            'unit_id' => $id,
            'unit_name' => 'Teknik Informatika',
            'unit_level' => 'PRODI',
        ]);
    }

    private function studyProgram(string $id = 'sp_teknik_informatika'): void
    {
        $this->unit();

        DB::table('study_programs')->insert([
            'study_program_id' => $id,
            'study_program_unit_id' => '55201',
            'study_program_name' => 'Teknik Informatika',
            'study_program_level' => 'S1',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function student(array $attributes = []): array
    {
        return $attributes + [
            'student_id' => 'std_'.uniqid(),
            'student_user_id' => User::factory()->create()->user_id,
            'student_nim' => '1153'.random_int(100000, 999999),
            'student_full_name' => 'Mahasiswa Uji',
            'student_study_program_id' => 'sp_teknik_informatika',
            'student_entry_year' => 2025,
            'student_status' => 'AKTIF',
        ];
    }

    public function test_only_one_academic_period_may_be_active(): void
    {
        DB::table('academic_periods')->insert([
            'academic_period_id' => 'prd_20261',
            'academic_period_name' => '2026/2027 Ganjil',
            'academic_period_type' => 'GANJIL',
            'academic_period_is_active' => true,
            'academic_period_is_krs_phase' => true,
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('academic_periods_single_active');

        DB::table('academic_periods')->insert([
            'academic_period_id' => 'prd_20262',
            'academic_period_name' => '2026/2027 Genap',
            'academic_period_type' => 'GENAP',
            'academic_period_is_active' => true,
            'academic_period_is_krs_phase' => false,
        ]);
    }

    public function test_two_inactive_academic_periods_are_allowed(): void
    {
        foreach (['prd_20252', 'prd_20262'] as $id) {
            DB::table('academic_periods')->insert([
                'academic_period_id' => $id,
                'academic_period_name' => $id,
                'academic_period_type' => 'GENAP',
                'academic_period_is_active' => false,
                'academic_period_is_krs_phase' => false,
            ]);
        }

        $this->assertSame(2, DB::table('academic_periods')->count());
    }

    public function test_an_unknown_academic_period_type_is_refused(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('academic_periods_type_check');

        DB::table('academic_periods')->insert([
            'academic_period_id' => 'prd_x',
            'academic_period_name' => '2027/2028 Semester Baru',
            'academic_period_type' => 'TRIWULAN',
        ]);
    }

    public function test_an_unknown_student_status_is_refused(): void
    {
        $this->studyProgram();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('students_status_check');

        DB::table('students')->insert($this->student(['student_status' => 'BEKERJA']));
    }

    public function test_two_students_cannot_share_a_nim(): void
    {
        $this->studyProgram();
        DB::table('students')->insert($this->student(['student_nim' => '1153000001']));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('students_student_nim_unique');

        DB::table('students')->insert($this->student(['student_nim' => '1153000001']));
    }

    public function test_a_student_cannot_point_at_a_study_program_that_does_not_exist(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('students_student_study_program_id_foreign');

        DB::table('students')->insert($this->student(['student_study_program_id' => 'sp_tidak_ada']));
    }

    public function test_one_unit_carries_one_study_program_only(): void
    {
        $this->studyProgram();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('study_programs_study_program_unit_id_unique');

        DB::table('study_programs')->insert([
            'study_program_id' => 'sp_lain',
            'study_program_unit_id' => '55201',
            'study_program_name' => 'Program Studi Lain',
            'study_program_level' => 'S1',
        ]);
    }

    public function test_a_curriculum_is_unique_per_study_program_and_year(): void
    {
        $this->studyProgram();

        $row = [
            'curriculum_study_program_id' => 'sp_teknik_informatika',
            'curriculum_year' => 2025,
            'curriculum_name' => 'Kurikulum 2025',
        ];

        DB::table('curricula')->insert($row + ['curriculum_id' => 'cur_ti_2025']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('curricula_curriculum_study_program_id_curriculum_year_unique');

        DB::table('curricula')->insert($row + ['curriculum_id' => 'cur_ti_2025_copy']);
    }

    public function test_a_deleted_account_takes_its_student_profile_with_it(): void
    {
        $this->studyProgram();

        $student = $this->student();
        DB::table('students')->insert($student);

        DB::table('users')->where('user_id', $student['student_user_id'])->delete();

        $this->assertSame(0, DB::table('students')->count());
    }
}
