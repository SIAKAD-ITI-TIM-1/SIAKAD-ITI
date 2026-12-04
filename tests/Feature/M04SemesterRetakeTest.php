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
 * M04 semester status and retakes (FR-T1-013, FR-T1-036).
 *
 * The status answers the running semester with its credits and averages; the retake list
 * answers the courses whose best locked attempt did not pass, with the period it was taken in.
 */
class M04SemesterRetakeTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private const STUDENT = 'std_1153000001';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    private function tokenForIdentifier(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()
            ->createToken('api')->plainTextToken;
    }

    private function classRow(string $classId, string $courseId, string $periodId = 'prd_20261'): void
    {
        DB::table('classes')->insert([
            'class_id' => $classId,
            'class_course_id' => $courseId,
            'class_academic_period_id' => $periodId,
            'class_name' => $classId,
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.301',
            'class_system' => 'REGULER',
        ]);
    }

    private function gradeRow(
        string $gradeId,
        string $classId,
        string $courseId,
        string $letter,
        float $point,
        int $credits,
        string $periodId = 'prd_20261',
        int $attempt = 1,
    ): void {
        DB::table('grades')->insert([
            'grade_id' => $gradeId,
            'grade_student_id' => self::STUDENT,
            'grade_class_id' => $classId,
            'grade_course_id' => $courseId,
            'grade_academic_period_id' => $periodId,
            'grade_attempt_number' => $attempt,
            'grade_letter' => $letter,
            'grade_point' => $point,
            'grade_weight' => round($point * $credits, 2),
            'grade_publish_status' => 'LOCKED',
            'grade_updated_at' => now(),
        ]);
    }

    private function fetch(string $token, string $uri): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")->getJson($uri);
    }

    /**
     * Two passing grades in the running period and one failed course from the period before.
     */
    private function history(): void
    {
        $this->classRow('cls_101', 'crs_IF101');
        $this->classRow('cls_202', 'crs_IF202');
        $this->classRow('cls_301', 'crs_IF301', 'prd_20252');

        $this->gradeRow('grd_101', 'cls_101', 'crs_IF101', 'A', 4.00, 3);
        $this->gradeRow('grd_202', 'cls_202', 'crs_IF202', 'B', 3.00, 3);
        $this->gradeRow('grd_301', 'cls_301', 'crs_IF301', 'E', 0.00, 3, 'prd_20252');
    }

    public function test_the_semester_status_answers_the_running_semester(): void
    {
        $this->history();

        $response = $this->fetch($this->tokenForIdentifier('1153000001'), '/api/v1/semester-status');

        $response->assertOk()
            ->assertJsonPath('data.studentId', self::STUDENT)
            ->assertJsonPath('data.academicPeriodId', 'prd_20261')
            ->assertJsonPath('data.semesterNumber', 3)
            ->assertJsonPath('data.status', 'AKTIF')
            ->assertJsonPath('data.sksTaken', 6)
            ->assertJsonPath('data.totalCredits', 9)
            ->assertJsonPath('data.advisorLecturerId', null)
            ->assertJsonPath('data.advisorLecturerName', null);

        $this->assertEquals(3.5, $response->json('data.ips'));
        $this->assertEquals(2.33, $response->json('data.ipk'));
    }

    public function test_the_retake_list_names_the_course_that_did_not_pass(): void
    {
        $this->history();

        $response = $this->fetch($this->tokenForIdentifier('1153000001'), '/api/v1/retakes');

        $response->assertOk()->assertJsonPath('meta.totalItems', 1);

        $row = $response->json('data.0');

        $this->assertSame('IF301', $row['courseCode']);
        $this->assertSame('E', $row['letter']);
        $this->assertSame(3, $row['credits']);
        $this->assertSame('prd_20252', $row['academicPeriodId']);
        $this->assertSame(1, $row['attempt']);
    }

    public function test_a_passing_course_is_not_a_retake(): void
    {
        $this->history();

        $this->fetch($this->tokenForIdentifier('1153000001'), '/api/v1/retakes')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1);
    }

    public function test_a_staff_account_without_a_student_record_reads_nothing(): void
    {
        $this->fetch($this->tokenForIdentifier('9000000001'), '/api/v1/semester-status')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson('/api/v1/retakes')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }
}
