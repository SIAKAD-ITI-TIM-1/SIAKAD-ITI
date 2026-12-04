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
 * BR-034 enforced on the KRS item path (issue #166).
 *
 * IF202 requires IF101 with at least C. A student with no result, or with a D, cannot take
 * IF202; a C or better opens it. The check reads locked grades only, and the best attempt of a
 * repeated course is what counts.
 */
class M03PrerequisiteGateTest extends TestCase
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

        DB::table('course_prerequisites')->insert([
            'course_prerequisite_id' => 'cpr_if202',
            'course_prerequisite_course_id' => 'crs_IF202',
            'course_prerequisite_required_course_id' => 'crs_IF101',
            'course_prerequisite_min_grade_letter' => 'C',
            'course_prerequisite_created_at' => now(),
        ]);

        DB::table('classes')->insert([
            'class_id' => 'cls_202',
            'class_course_id' => 'crs_IF202',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF202 A',
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.301',
            'class_system' => 'REGULER',
        ]);
    }

    private function tokenForIdentifier(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()
            ->createToken('api')->plainTextToken;
    }

    private function openPlan(string $token): string
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/krs')
            ->assertOk()
            ->json('data.krsId');
    }

    private function addItem(string $token, string $krsId, string $classId): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/krs/{$krsId}/items", ['classId' => $classId]);
    }

    private function lockedGrade(
        string $letter,
        float $point,
        int $attempt = 1,
        string $status = 'LOCKED',
        string $classId = 'cls_101',
    ): void {
        DB::table('classes')->insertOrIgnore([
            'class_id' => $classId,
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20252',
            'class_name' => 'IF101 '.$classId,
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.101',
            'class_system' => 'REGULER',
        ]);

        DB::table('grades')->insert([
            'grade_id' => 'grd_101_'.$attempt,
            'grade_student_id' => self::STUDENT,
            'grade_class_id' => $classId,
            'grade_course_id' => 'crs_IF101',
            'grade_academic_period_id' => 'prd_20252',
            'grade_attempt_number' => $attempt,
            'grade_letter' => $letter,
            'grade_point' => $point,
            'grade_weight' => round($point * 3, 2),
            'grade_publish_status' => $status,
            'grade_updated_at' => now(),
        ]);
    }

    public function test_a_course_without_its_prerequisite_cannot_be_taken(): void
    {
        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->addItem($token, $krsId, 'cls_202')
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'classId')
            ->assertJsonPath(
                'error.details.0.message',
                'Mata kuliah prasyarat IF101 (minimal C) belum lulus.',
            );

        $this->assertSame(0, DB::table('krs_items')->count());
    }

    public function test_a_passed_prerequisite_opens_the_course(): void
    {
        $this->lockedGrade('C', 2.00);

        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->addItem($token, $krsId, 'cls_202')
            ->assertStatus(201)
            ->assertJsonPath('data.totalCredits', 3);
    }

    public function test_a_grade_below_the_minimum_is_not_enough(): void
    {
        $this->lockedGrade('D', 1.00);

        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->addItem($token, $krsId, 'cls_202')
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'classId');
    }

    public function test_the_better_attempt_is_the_one_that_counts(): void
    {
        // Two attempts of the same course sit in two classes, because one class holds one
        // grade per student (the ERD key).
        $this->lockedGrade('D', 1.00, 1);
        $this->lockedGrade('B', 3.00, 2, 'LOCKED', 'cls_101b');

        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->addItem($token, $krsId, 'cls_202')
            ->assertStatus(201);
    }

    public function test_a_grade_that_is_not_locked_yet_does_not_satisfy_the_rule(): void
    {
        $this->lockedGrade('A', 4.00, 1, 'PUBLISHED');

        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->addItem($token, $krsId, 'cls_202')
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'classId');
    }
}
