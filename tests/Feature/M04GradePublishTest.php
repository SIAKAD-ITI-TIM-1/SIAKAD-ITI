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
 * M04 announcing and locking a class (FR-T1-058 AC 2, AC 3, and AC 4).
 *
 * Announce shows the components but keeps KHS empty; lock makes the finals count; only the
 * academic administrator may take a lock off again, and each step leaves one audit row.
 */
class M04GradePublishTest extends TestCase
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

    private function classRow(string $classId = 'cls_ajar', string $lecturerId = 'lec_0415088501'): void
    {
        DB::table('classes')->insert([
            'class_id' => $classId,
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => $classId,
            'class_lecturer_id' => $lecturerId,
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.301',
            'class_system' => 'REGULER',
        ]);
    }

    private function gradeRow(
        string $gradeId,
        string $status,
        string $classId = 'cls_ajar',
        string $studentId = self::STUDENT,
    ): void {
        DB::table('grades')->insert([
            'grade_id' => $gradeId,
            'grade_student_id' => $studentId,
            'grade_class_id' => $classId,
            'grade_course_id' => 'crs_IF101',
            'grade_academic_period_id' => 'prd_20261',
            'grade_attempt_number' => 1,
            'grade_letter' => $status === 'DRAFT' ? null : 'A',
            'grade_point' => $status === 'DRAFT' ? null : 4.00,
            'grade_weight' => $status === 'DRAFT' ? null : 12.00,
            'grade_publish_status' => $status,
            'grade_updated_at' => now(),
        ]);
    }

    private function submit(string $token, string $uri): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")->postJson($uri);
    }

    public function test_a_lecturer_announces_the_class_and_pressing_it_twice_changes_nothing(): void
    {
        $this->classRow();
        // Two students in one class: one grade per (student, class), the ERD key.
        $this->gradeRow('grd_1', 'DRAFT');
        $this->gradeRow('grd_2', 'DRAFT', studentId: 'std_1153000002');

        $token = $this->tokenForIdentifier('0415088501');

        $this->submit($token, '/api/v1/classes/cls_ajar/grades/publish')
            ->assertOk()
            ->assertJsonPath('data.classId', 'cls_ajar')
            ->assertJsonPath('data.affected', 2)
            ->assertJsonPath('data.status', 'PUBLISHED');

        $this->assertSame(2, DB::table('grades')->where('grade_publish_status', 'PUBLISHED')->count());
        $this->assertNotNull(DB::table('grades')->where('grade_id', 'grd_1')->value('grade_published_at'));

        $this->submit($token, '/api/v1/classes/cls_ajar/grades/publish')
            ->assertOk()
            ->assertJsonPath('data.affected', 0);
    }

    public function test_locking_moves_only_the_grades_that_were_announced(): void
    {
        $this->classRow();
        $this->gradeRow('grd_umum', 'PUBLISHED');
        $this->gradeRow('grd_draf', 'DRAFT', studentId: 'std_1153000002');

        $this->submit($this->tokenForIdentifier('0415088501'), '/api/v1/classes/cls_ajar/grades/lock')
            ->assertOk()
            ->assertJsonPath('data.affected', 1)
            ->assertJsonPath('data.status', 'LOCKED');

        $locked = DB::table('grades')->where('grade_id', 'grd_umum')->first();
        $draft = DB::table('grades')->where('grade_id', 'grd_draf')->first();

        $this->assertSame('LOCKED', $locked->grade_publish_status);
        $this->assertSame('usr_0415088501', $locked->grade_locked_by);
        $this->assertNotNull($locked->grade_locked_at);

        // A grade nobody announced cannot be locked: the lecturer forgot it, and hiding it
        // behind a lock would say it was published when it never was.
        $this->assertSame('DRAFT', $draft->grade_publish_status);
    }

    public function test_another_lecturer_cannot_announce_the_class(): void
    {
        $other = User::factory()->create();
        DB::table('lecturers')->insert([
            'lecturer_id' => 'lec_9000000009',
            'lecturer_user_id' => $other->user_id,
            'lecturer_nidn' => '9000000009',
            'lecturer_full_name' => 'Dosen Lain',
            'lecturer_unit_id' => '55201',
            'lecturer_status' => 'AKTIF',
        ]);

        $this->classRow(lecturerId: 'lec_9000000009');
        $this->gradeRow('grd_1', 'DRAFT');

        $this->submit($this->tokenForIdentifier('0415088501'), '/api/v1/classes/cls_ajar/grades/publish')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->assertSame('DRAFT', DB::table('grades')->where('grade_id', 'grd_1')->value('grade_publish_status'));
    }

    public function test_the_academic_administrator_takes_a_lock_off_and_the_act_is_recorded(): void
    {
        $this->classRow();
        $this->gradeRow('grd_1', 'LOCKED');

        $this->submit($this->tokenForIdentifier('9000000001'), '/api/v1/grades/grd_1/unlock')
            ->assertOk()
            ->assertJsonPath('data.status', 'PUBLISHED');

        $row = DB::table('grades')->where('grade_id', 'grd_1')->first();

        $this->assertSame('PUBLISHED', $row->grade_publish_status);
        $this->assertNotNull($row->grade_unlocked_at);
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'grade.unlocked')->count());
    }

    public function test_a_lecturer_cannot_unlock(): void
    {
        $this->classRow();
        $this->gradeRow('grd_1', 'LOCKED');

        $this->submit($this->tokenForIdentifier('0415088501'), '/api/v1/grades/grd_1/unlock')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->assertSame('LOCKED', DB::table('grades')->where('grade_id', 'grd_1')->value('grade_publish_status'));
    }

    public function test_an_unknown_class_answers_not_found(): void
    {
        $this->submit($this->tokenForIdentifier('0415088501'), '/api/v1/classes/cls_tidakada/grades/lock')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->postJson('/api/v1/classes/cls_ajar/grades/publish')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }
}
