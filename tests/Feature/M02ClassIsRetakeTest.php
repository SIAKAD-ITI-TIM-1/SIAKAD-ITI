<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The `isRetake` filter on GET /classes (issue #144).
 *
 * A retake is a course whose best locked grade does not pass, so the filter is about the
 * caller's own record: a student narrows the list to the courses they have to repeat, and a
 * staff account — which has no grades of its own — is answered 422 with the parameter named.
 */
class M02ClassIsRetakeTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();

        foreach ([['cls_101', 'crs_IF101'], ['cls_202', 'crs_IF202']] as [$classId, $courseId]) {
            DB::table('classes')->insert([
                'class_id' => $classId,
                'class_course_id' => $courseId,
                'class_academic_period_id' => 'prd_20261',
                'class_name' => $classId,
                'class_lecturer_id' => 'lec_0415088501',
                'class_day' => 'SENIN',
                'class_start_time' => '08:00',
                'class_end_time' => '10:30',
                'class_room' => 'R.301',
                'class_system' => 'REGULER',
            ]);
        }
    }

    private function failed(string $courseId, string $classId): void
    {
        DB::table('grades')->insert([
            'grade_id' => 'grd_'.$courseId,
            'grade_student_id' => 'std_1153000001',
            'grade_class_id' => $classId,
            'grade_course_id' => $courseId,
            'grade_academic_period_id' => 'prd_20252',
            'grade_attempt_number' => 1,
            'grade_letter' => 'E',
            'grade_point' => 0.00,
            'grade_weight' => 0.00,
            'grade_publish_status' => 'LOCKED',
            'grade_updated_at' => now(),
        ]);
    }

    private function tokenForIdentifier(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()
            ->createToken('api')->plainTextToken;
    }

    private function fetch(string $token, string $query): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/classes?'.$query);
    }

    /**
     * @return list<string>
     */
    private function classIds(TestResponse $response): array
    {
        return array_column($response->json('data'), 'classId');
    }

    public function test_a_student_narrows_the_list_to_the_courses_they_must_repeat(): void
    {
        $this->failed('crs_IF101', 'cls_101');

        $response = $this->fetch($this->tokenForIdentifier('1153000001'), 'isRetake=true');

        $response->assertOk();

        $this->assertSame(['cls_101'], $this->classIds($response));
    }

    public function test_the_other_way_round_hides_the_course_to_repeat(): void
    {
        $this->failed('crs_IF101', 'cls_101');

        $response = $this->fetch($this->tokenForIdentifier('1153000001'), 'isRetake=false');

        $response->assertOk();

        $this->assertSame(['cls_202'], $this->classIds($response));
    }

    public function test_a_student_without_a_failed_course_reads_an_empty_list(): void
    {
        $this->fetch($this->tokenForIdentifier('1153000001'), 'isRetake=true')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 0);
    }

    public function test_a_staff_account_cannot_use_the_filter(): void
    {
        $this->fetch($this->tokenForIdentifier('9000000001'), 'isRetake=true')
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'isRetake');
    }
}
