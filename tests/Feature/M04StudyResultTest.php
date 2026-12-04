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
 * M04 KHS, transcript, and progress (FR-T1-013, FR-T1-027).
 *
 * Only a locked grade counts: IPS is the weighted average of one period, IPK covers every
 * locked grade, IPK lulus drops what was not passed, and the transcript keeps the best
 * attempt of each course.
 */
class M04StudyResultTest extends TestCase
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

    private function classRow(string $classId, string $courseId): void
    {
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

    private function gradeRow(
        string $gradeId,
        string $classId,
        string $courseId,
        string $letter,
        float $point,
        int $credits,
        string $status = 'LOCKED',
        int $attempt = 1,
        string $periodId = 'prd_20261',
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
            'grade_publish_status' => $status,
            'grade_updated_at' => now(),
        ]);
    }

    /**
     * IF101 (3 SKS, A) and IF202 (3 SKS, B), both locked in the running period.
     */
    private function twoLockedGrades(): void
    {
        $this->classRow('cls_101', 'crs_IF101');
        $this->classRow('cls_202', 'crs_IF202');

        $this->gradeRow('grd_101', 'cls_101', 'crs_IF101', 'A', 4.00, 3);
        $this->gradeRow('grd_202', 'cls_202', 'crs_IF202', 'B', 3.00, 3);
    }

    private function fetch(string $token, string $uri): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")->getJson($uri);
    }

    public function test_the_khs_sums_the_locked_grades_of_the_period(): void
    {
        $this->twoLockedGrades();

        $response = $this->fetch($this->tokenForIdentifier('1153000001'), '/api/v1/khs');

        $response->assertOk()
            ->assertJsonPath('data.studentId', self::STUDENT)
            ->assertJsonPath('data.academicPeriodId', 'prd_20261')
            ->assertJsonPath('data.totalCredits', 6)
            ->assertJsonPath('data.lockedByQuestionnaire', false);

        // (12,00 + 9,00) / 6 SKS = 3,50
        $this->assertEquals(3.5, $response->json('data.ips'));
        $this->assertEquals(3.5, $response->json('data.ipk'));
        $this->assertCount(2, $response->json('data.items'));
    }

    public function test_a_grade_that_is_not_locked_stays_out_of_the_khs(): void
    {
        $this->twoLockedGrades();

        $this->classRow('cls_301', 'crs_IF301');
        $this->gradeRow('grd_301', 'cls_301', 'crs_IF301', 'A', 4.00, 3, 'PUBLISHED');

        $this->fetch($this->tokenForIdentifier('1153000001'), '/api/v1/khs')
            ->assertOk()
            ->assertJsonPath('data.totalCredits', 6);
    }

    public function test_the_ipk_counts_a_failed_course_while_the_passing_ipk_does_not(): void
    {
        $this->twoLockedGrades();

        $this->classRow('cls_102', 'crs_IF102');
        $this->gradeRow('grd_102', 'cls_102', 'crs_IF102', 'E', 0.00, 3);

        $response = $this->fetch($this->tokenForIdentifier('1153000001'), '/api/v1/transcript');

        $response->assertOk();

        // (12,00 + 9,00 + 0,00) / 9 SKS = 2,33; the passed pair stays at 3,50.
        $this->assertEquals(2.33, $response->json('data.ipk'));
        $this->assertEquals(3.5, $response->json('data.ipkLulus'));
    }

    public function test_the_transcript_keeps_one_row_per_course_with_the_best_attempt(): void
    {
        $this->classRow('cls_101', 'crs_IF101');
        $this->classRow('cls_101b', 'crs_IF101');

        $this->gradeRow('grd_101a', 'cls_101', 'crs_IF101', 'C', 2.00, 3, attempt: 1);
        $this->gradeRow('grd_101b', 'cls_101b', 'crs_IF101', 'A', 4.00, 3, attempt: 2);

        $response = $this->fetch($this->tokenForIdentifier('1153000001'), '/api/v1/transcript');

        $response->assertOk()->assertJsonPath('data.totalCredits', 3);

        $items = $response->json('data.items');

        $this->assertCount(1, $items);
        $this->assertSame('A', $items[0]['letter']);
        $this->assertEquals(4, $items[0]['point']);
        $this->assertSame(1, $items[0]['semester']);
    }

    public function test_the_progress_counts_the_credits_that_passed_against_the_floor(): void
    {
        $this->twoLockedGrades();

        $response = $this->fetch($this->tokenForIdentifier('1153000001'), '/api/v1/progress');

        $response->assertOk()
            ->assertJsonPath('data.status', 'AKTIF')
            ->assertJsonPath('data.sksLulus', 6)
            ->assertJsonPath('data.sksTempuh', 6)
            ->assertJsonPath('data.batasLulus', 144)
            ->assertJsonPath('data.sksBelumLulus', 138)
            ->assertJsonPath('data.peringatanDo', false);

        $this->assertEquals(4.17, $response->json('data.percentage'));
        $this->assertEquals(2.0, $response->json('data.ipMinimum'));
    }

    public function test_a_staff_account_without_a_student_record_reads_nothing(): void
    {
        $this->fetch($this->tokenForIdentifier('9000000002'), '/api/v1/khs')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson('/api/v1/transcript')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }
}
