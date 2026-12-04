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
 * M04 writing a grade (FR-T1-012, FR-T1-058 AC 4).
 *
 * The client sends component scores; the letter, the point, and the weight are computed by
 * the server from the class weights. A locked grade refuses every change with 409, and each
 * change leaves the old and the new arithmetic in the audit trail.
 */
class M04GradeWriteTest extends TestCase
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

    /**
     * A class of IF101 (3 credits) with the component weights the lecturer decided on
     * (BR-046), and one DRAFT grade inside it.
     */
    private function gradedClass(
        string $classId = 'cls_ajar',
        string $lecturerId = 'lec_0415088501',
        array $weights = ['tugas' => 30, 'uts' => 30, 'uas' => 40],
        string $status = 'DRAFT',
    ): string {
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
            'class_grade_components' => json_encode($weights),
        ]);

        $gradeId = 'grd_'.$classId;

        DB::table('grades')->insert([
            'grade_id' => $gradeId,
            'grade_student_id' => self::STUDENT,
            'grade_class_id' => $classId,
            'grade_course_id' => 'crs_IF101',
            'grade_academic_period_id' => 'prd_20261',
            'grade_attempt_number' => 1,
            'grade_publish_status' => $status,
            'grade_updated_at' => now(),
        ]);

        return $gradeId;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function write(string $token, string $gradeId, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/v1/grades/{$gradeId}", $body);
    }

    public function test_a_lecturer_writes_the_scores_and_the_server_computes_the_grade(): void
    {
        $gradeId = $this->gradedClass();

        // (80×30 + 70×30 + 90×40) / 100 = 81,00 -> A (4,00) -> weight 4,00 × 3 SKS = 12,00
        $this->write($this->tokenForIdentifier('0415088501'), $gradeId, [
            'componentScores' => ['tugas' => 80, 'uts' => 70, 'uas' => 90],
        ])
            ->assertOk()
            ->assertJsonPath('data.letter', 'A')
            ->assertJsonPath('data.status', 'DRAFT');

        $row = DB::table('grades')->where('grade_id', $gradeId)->first();

        $this->assertEquals(81, (float) $row->grade_final_score);
        $this->assertEquals(4.00, (float) $row->grade_point);
        $this->assertEquals(12.00, (float) $row->grade_weight);
        $this->assertSame('usr_0415088501', $row->grade_updated_by);
    }

    public function test_the_lecturer_may_type_the_final_score_instead(): void
    {
        $gradeId = $this->gradedClass();

        $this->write($this->tokenForIdentifier('0415088501'), $gradeId, [
            'componentScores' => ['tugas' => 80],
            'finalScore' => 64.5,
        ])
            ->assertOk()
            ->assertJsonPath('data.letter', 'B-');

        $row = DB::table('grades')->where('grade_id', $gradeId)->first();

        $this->assertEquals(2.75, (float) $row->grade_point);
        $this->assertEquals(8.25, (float) $row->grade_weight);
    }

    public function test_a_missing_component_leaves_the_letter_open(): void
    {
        $gradeId = $this->gradedClass();

        $this->write($this->tokenForIdentifier('0415088501'), $gradeId, [
            'componentScores' => ['tugas' => 80],
        ])
            ->assertOk()
            ->assertJsonPath('data.letter', '')
            ->assertJsonPath('data.finalScore', null);

        $this->assertNull(DB::table('grades')->where('grade_id', $gradeId)->value('grade_letter'));
    }

    public function test_a_lecturer_cannot_write_another_lecturers_class(): void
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

        $gradeId = $this->gradedClass(lecturerId: 'lec_9000000009');

        $this->write($this->tokenForIdentifier('0415088501'), $gradeId, [
            'componentScores' => ['tugas' => 80, 'uts' => 70, 'uas' => 90],
        ])
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->assertNull(DB::table('grades')->where('grade_id', $gradeId)->value('grade_final_score'));
    }

    public function test_the_academic_administrator_writes_any_class(): void
    {
        $gradeId = $this->gradedClass();

        $this->write($this->tokenForIdentifier('9000000001'), $gradeId, [
            'componentScores' => ['tugas' => 80, 'uts' => 70, 'uas' => 90],
        ])
            ->assertOk()
            ->assertJsonPath('data.letter', 'A');
    }

    public function test_a_locked_grade_refuses_a_change(): void
    {
        $gradeId = $this->gradedClass(status: 'LOCKED');

        $this->write($this->tokenForIdentifier('0415088501'), $gradeId, [
            'componentScores' => ['tugas' => 10, 'uts' => 10, 'uas' => 10],
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT');

        $row = DB::table('grades')->where('grade_id', $gradeId)->first();

        $this->assertNull($row->grade_component_scores);
        $this->assertSame('LOCKED', $row->grade_publish_status);
    }

    public function test_a_score_outside_the_range_is_a_validation_error(): void
    {
        $gradeId = $this->gradedClass();

        $this->write($this->tokenForIdentifier('0415088501'), $gradeId, [
            'componentScores' => ['tugas' => 80, 'uts' => 70, 'uas' => 140],
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'componentScores.uas');
    }

    public function test_the_change_is_written_to_the_audit_trail_with_the_old_and_new_letter(): void
    {
        $gradeId = $this->gradedClass();
        $token = $this->tokenForIdentifier('0415088501');

        $this->write($token, $gradeId, ['componentScores' => ['tugas' => 80, 'uts' => 70, 'uas' => 90]])
            ->assertOk();

        $this->write($token, $gradeId, ['componentScores' => ['tugas' => 50, 'uts' => 50, 'uas' => 50]])
            ->assertOk()
            ->assertJsonPath('data.letter', 'C');

        $logs = DB::table('audit_logs')->where('audit_log_action', 'grade.updated')->orderBy('audit_log_created_at')->get();

        $this->assertCount(2, $logs);

        $changes = json_decode((string) $logs[1]->audit_log_changes, true);

        $this->assertSame('A', $changes['details']['before']['letter']);
        $this->assertSame('C', $changes['details']['after']['letter']);
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $gradeId = $this->gradedClass();

        $this->putJson("/api/v1/grades/{$gradeId}", ['componentScores' => ['tugas' => 80]])
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }
}
