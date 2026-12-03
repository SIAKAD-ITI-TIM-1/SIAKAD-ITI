<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * POST, PUT, and DELETE /courses. Only ADMIN_ACADEMIC may write; a duplicate code
 * is 409 DUPLICATE_RESOURCE, a broken body is 422 VALIDATION_ERROR.
 */
class M02CourseWriteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
    }

    private function tokenFor(string ...$roles): string
    {
        $user = User::factory()->create();

        foreach ($roles as $role) {
            $user->roles()->attach($role);
        }

        return $user->createToken('api')->plainTextToken;
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function body(array $override = []): array
    {
        return $override + [
            'code' => 'IF401',
            'name' => 'Rekayasa Perangkat Lunak',
            'credits' => 3,
            'semester' => 5,
            'type' => 'WAJIB',
            'curriculumId' => 'cur_ti_2025',
        ];
    }

    public function test_an_admin_creates_a_course_and_it_lands_in_the_curriculum(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->postJson('/api/v1/courses', $this->body())
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 201)
            ->assertJsonPath('data.code', 'IF401')
            ->assertJsonPath('data.credits', 3)
            ->assertJsonPath('data.curriculumId', 'cur_ti_2025')
            ->assertJsonPath('data.studyProgramId', 'sp_teknik_informatika');

        $created = DB::table('courses')->where('course_code', 'IF401')->first();
        $this->assertNotNull($created);
        $this->assertSame(1, DB::table('curriculum_courses')->where('curriculum_course_course_id', $created->course_id)->count());
        $this->assertSame(19, DB::table('courses')->count());
    }

    public function test_a_course_created_in_semester_nine_can_be_listed_by_its_own_filter(): void
    {
        // #156: the write path has always accepted 1–14 while the list filter stopped at
        // 8, so a course could be created and searched for but never listed by the filter
        // that exists for it. Whatever the write path allows must be readable back.
        $admin = $this->tokenFor('role_admin_academic');

        $this->withHeader('Authorization', 'Bearer '.$admin)
            ->postJson('/api/v1/courses', $this->body(['code' => 'IF901', 'semester' => 9]))
            ->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer '.$admin)
            ->getJson('/api/v1/courses?semester=9')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'IF901')
            ->assertJsonPath('data.0.semester', 9)
            ->assertJsonPath('meta.totalItems', 1);
    }

    public function test_a_duplicate_code_is_a_conflict(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->postJson('/api/v1/courses', $this->body(['code' => 'IF101']))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.type', 'DUPLICATE_RESOURCE');

        $this->assertSame(18, DB::table('courses')->count());
    }

    public function test_a_body_outside_the_rules_is_a_validation_error(): void
    {
        $token = $this->tokenFor('role_admin_academic');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/courses', $this->body(['credits' => 7]))
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'credits');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/courses', $this->body(['curriculumId' => 'cur_tidak_ada']))
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'curriculumId');
    }

    public function test_a_reading_role_cannot_write(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_student'))
            ->postJson('/api/v1/courses', $this->body())
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->assertSame(18, DB::table('courses')->count());
    }

    public function test_writing_without_a_token_is_unauthorized(): void
    {
        $this->postJson('/api/v1/courses', $this->body())
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_an_admin_updates_a_course(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->putJson('/api/v1/courses/crs_IF201', $this->body([
                'code' => 'IF201',
                'name' => 'Struktur Data Lanjut',
                'credits' => 4,
                'semester' => 2,
            ]))
            ->assertOk()
            ->assertJsonPath('data.name', 'Struktur Data Lanjut')
            ->assertJsonPath('data.credits', 4);

        $this->assertSame('Struktur Data Lanjut', DB::table('courses')->where('course_id', 'crs_IF201')->value('course_name'));
    }

    public function test_updating_a_missing_course_is_not_found(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->putJson('/api/v1/courses/crs_tidak_ada', $this->body())
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_updating_to_a_code_another_course_holds_is_a_conflict(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->putJson('/api/v1/courses/crs_IF201', $this->body(['code' => 'IF101']))
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'DUPLICATE_RESOURCE');

        $this->assertSame('IF201', DB::table('courses')->where('course_id', 'crs_IF201')->value('course_code'));
    }

    public function test_an_admin_deletes_a_course_and_its_placement(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->deleteJson('/api/v1/courses/crs_IF302')
            ->assertNoContent();

        $this->assertSame(0, DB::table('courses')->where('course_id', 'crs_IF302')->count());
        $this->assertSame(0, DB::table('curriculum_courses')->where('curriculum_course_course_id', 'crs_IF302')->count());
        $this->assertSame(17, DB::table('courses')->count());
    }

    public function test_deleting_a_missing_course_is_not_found(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->deleteJson('/api/v1/courses/crs_tidak_ada')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_course_a_class_uses_cannot_be_deleted(): void
    {
        $user = User::factory()->create(['user_identifier' => '0415088599']);

        DB::table('lecturers')->insert([
            'lecturer_id' => 'lec_probe',
            'lecturer_user_id' => $user->user_id,
            'lecturer_nidn' => '0415088599',
            'lecturer_full_name' => 'Dosen Uji',
            'lecturer_unit_id' => '55201',
            'lecturer_status' => 'AKTIF',
        ]);

        DB::table('classes')->insert([
            'class_id' => 'cls_probe',
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 A',
            'class_lecturer_id' => 'lec_probe',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'Ruang 301',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->deleteJson('/api/v1/courses/crs_IF101')
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT');

        $this->assertSame(1, DB::table('courses')->where('course_id', 'crs_IF101')->count());
    }
}
