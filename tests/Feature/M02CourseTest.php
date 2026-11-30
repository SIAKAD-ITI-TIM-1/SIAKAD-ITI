<?php

namespace Tests\Feature;

use Database\Seeders\CourseSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The course catalogue and the placements that put a course inside a curriculum:
 * constraints from the ERD, plus the demo catalogue the seeders write.
 */
class M02CourseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function course(array $attributes = []): array
    {
        return $attributes + [
            'course_id' => 'crs_TST'.random_int(100, 999),
            'course_study_program_id' => 'sp_teknik_informatika',
            'course_code' => 'TST'.random_int(100, 999),
            'course_name' => 'Mata Kuliah Uji',
            'course_sks' => 3,
            'course_semester' => 1,
            'course_type' => 'WAJIB',
        ];
    }

    public function test_the_course_seeder_can_be_run_twice_without_adding_rows(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);

        $first = [DB::table('courses')->count(), DB::table('curriculum_courses')->count()];

        $this->seed(CourseSeeder::class);

        $this->assertSame($first, [DB::table('courses')->count(), DB::table('curriculum_courses')->count()]);
        $this->assertSame([18, 18], $first);
    }

    public function test_every_curriculum_offers_six_courses_across_semesters_one_to_four(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);

        foreach (['cur_ti_2025', 'cur_si_2025', 'cur_te_2025'] as $curriculum) {
            $placements = DB::table('curriculum_courses')
                ->where('curriculum_course_curriculum_id', $curriculum)
                ->orderBy('curriculum_course_semester')
                ->get();

            $this->assertCount(6, $placements, $curriculum);
            $this->assertSame([1, 1, 2, 3, 4, 4], $placements->pluck('curriculum_course_semester')->all(), $curriculum);
        }
    }

    public function test_a_course_code_is_unique(): void
    {
        $this->seed(MasterDataSeeder::class);
        DB::table('courses')->insert($this->course(['course_code' => 'IF999']));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('courses_course_code_unique');

        DB::table('courses')->insert($this->course(['course_code' => 'IF999']));
    }

    public function test_zero_credits_are_refused(): void
    {
        $this->seed(MasterDataSeeder::class);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('courses_sks_check');

        DB::table('courses')->insert($this->course(['course_sks' => 0]));
    }

    public function test_more_than_six_credits_are_refused(): void
    {
        $this->seed(MasterDataSeeder::class);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('courses_sks_check');

        DB::table('courses')->insert($this->course(['course_sks' => 7]));
    }

    public function test_a_course_type_outside_the_enum_is_refused(): void
    {
        $this->seed(MasterDataSeeder::class);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('courses_type_check');

        DB::table('courses')->insert($this->course(['course_type' => 'PILIHAN_BEBAS']));
    }

    public function test_a_course_needs_an_existing_study_program(): void
    {
        $this->seed(MasterDataSeeder::class);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('courses_course_study_program_id_foreign');

        DB::table('courses')->insert($this->course(['course_study_program_id' => 'sp_tidak_ada']));
    }

    public function test_a_course_appears_once_in_a_curriculum(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('curriculum_courses_curriculum_course_unique');

        DB::table('curriculum_courses')->insert([
            'curriculum_course_id' => 'cuc_duplicate',
            'curriculum_course_curriculum_id' => 'cur_ti_2025',
            'curriculum_course_course_id' => 'crs_IF101',
            'curriculum_course_semester' => 1,
        ]);
    }

    public function test_a_course_that_sits_in_a_curriculum_cannot_be_deleted(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('curriculum_courses_curriculum_course_course_id_foreign');

        DB::table('courses')->where('course_id', 'crs_IF101')->delete();
    }

    public function test_deleting_a_curriculum_takes_its_placements_with_it(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);

        DB::table('curricula')->where('curriculum_id', 'cur_te_2025')->delete();

        $this->assertSame(0, DB::table('curriculum_courses')->where('curriculum_course_curriculum_id', 'cur_te_2025')->count());
        $this->assertSame(18, DB::table('courses')->count(), 'the catalogue itself must survive');
    }
}
