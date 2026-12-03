<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * GET, POST, and DELETE /courses/{courseId}/prerequisites (CR-2026-09).
 *
 * Reading is master data for all seven contract roles; writing is ADMIN_ACADEMIC
 * alone. The three refusals the contract names — a repeated pair (409), a course that
 * requires itself (422), and a pair that closes a one-step loop (422) — are proved on
 * the side that would otherwise pass silently, together with the negative cases: a
 * missing course is a 404, a missing required course is a 422, and no refusal writes
 * an audit row or a table row.
 */
class M02CoursePrerequisiteTest extends TestCase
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

    private function seedPair(string $courseId = 'crs_IF302', string $requiredCourseId = 'crs_IF201', string $letter = 'C'): string
    {
        $id = 'cpr_'.$courseId.'_'.$requiredCourseId;

        DB::table('course_prerequisites')->insert([
            'course_prerequisite_id' => $id,
            'course_prerequisite_course_id' => $courseId,
            'course_prerequisite_required_course_id' => $requiredCourseId,
            'course_prerequisite_min_grade_letter' => $letter,
            'course_prerequisite_created_at' => now(),
            'course_prerequisite_updated_at' => now(),
        ]);

        return $id;
    }

    public function test_an_admin_records_a_prerequisite_and_the_letter_defaults_to_d(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->postJson('/api/v1/courses/crs_IF302/prerequisites', ['requiredCourseId' => 'crs_IF201'])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.requiredCourseId', 'crs_IF201')
            ->assertJsonPath('data.requiredCourseCode', 'IF201')
            ->assertJsonPath('data.requiredCourseName', 'Struktur Data')
            ->assertJsonPath('data.minGradeLetter', 'D');

        $this->assertSame(1, DB::table('course_prerequisites')->count());
        $this->assertSame(
            1,
            DB::table('audit_logs')->where('audit_log_action', 'course_prerequisite.created')->count(),
        );
    }

    public function test_an_explicit_minimum_letter_is_stored(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->postJson('/api/v1/courses/crs_IF302/prerequisites', [
                'requiredCourseId' => 'crs_IF101',
                'minGradeLetter' => 'B+',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.minGradeLetter', 'B+');
    }

    public function test_a_letter_outside_the_enum_is_a_validation_error(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->postJson('/api/v1/courses/crs_IF302/prerequisites', [
                'requiredCourseId' => 'crs_IF101',
                'minGradeLetter' => 'Z',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'minGradeLetter');

        $this->assertSame(0, DB::table('course_prerequisites')->count());
    }

    public function test_a_repeated_pair_is_a_conflict(): void
    {
        $this->seedPair();

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->postJson('/api/v1/courses/crs_IF302/prerequisites', ['requiredCourseId' => 'crs_IF201'])
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'DUPLICATE_RESOURCE');

        $this->assertSame(1, DB::table('course_prerequisites')->count());
    }

    public function test_a_course_cannot_require_itself(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->postJson('/api/v1/courses/crs_IF201/prerequisites', ['requiredCourseId' => 'crs_IF201'])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'requiredCourseId');

        $this->assertSame(0, DB::table('course_prerequisites')->count());
    }

    public function test_a_pair_that_closes_a_one_step_loop_is_refused(): void
    {
        $this->seedPair('crs_IF302', 'crs_IF201');

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_admin_academic'))
            ->postJson('/api/v1/courses/crs_IF201/prerequisites', ['requiredCourseId' => 'crs_IF302'])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'requiredCourseId');

        $this->assertSame(1, DB::table('course_prerequisites')->count());
    }

    public function test_missing_records_are_named_separately(): void
    {
        $token = $this->tokenFor('role_admin_academic');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/courses/crs_tidak_ada/prerequisites', ['requiredCourseId' => 'crs_IF201'])
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/courses/crs_IF302/prerequisites', ['requiredCourseId' => 'crs_tidak_ada'])
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'requiredCourseId');
    }

    public function test_a_lecturer_reads_the_list_of_one_course(): void
    {
        $this->seedPair();
        $token = $this->tokenFor('role_lecturer');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/courses/crs_IF302/prerequisites')
            ->assertStatus(200)
            ->assertJsonPath('data.0.requiredCourseCode', 'IF201')
            ->assertJsonPath('data.0.minGradeLetter', 'C')
            ->assertJsonPath('meta.totalItems', 1);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/courses/crs_tidak_ada/prerequisites')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_an_admin_deletes_a_pair_and_another_course_cannot(): void
    {
        $id = $this->seedPair();
        $token = $this->tokenFor('role_admin_academic');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/api/v1/courses/crs_IF301/prerequisites/'.$id)
            ->assertStatus(404);

        $this->assertSame(1, DB::table('course_prerequisites')->count());

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/api/v1/courses/crs_IF302/prerequisites/'.$id)
            ->assertStatus(204);

        $this->assertSame(0, DB::table('course_prerequisites')->count());
        $this->assertSame(
            1,
            DB::table('audit_logs')->where('audit_log_action', 'course_prerequisite.deleted')->count(),
        );
    }

    public function test_writing_without_the_admin_role_is_refused(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor('role_student'))
            ->postJson('/api/v1/courses/crs_IF302/prerequisites', ['requiredCourseId' => 'crs_IF201'])
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->assertSame(0, DB::table('course_prerequisites')->count());
    }

    public function test_reading_without_a_token_is_unauthorized(): void
    {
        $this->getJson('/api/v1/courses/crs_IF302/prerequisites')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }
}
