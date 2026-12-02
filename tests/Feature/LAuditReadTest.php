<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AuditAction;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Module L — every read endpoint leaves one audit row (FR-014, T-90).
 *
 * A read is recorded by the middleware, not by the controller, so the list below is the
 * proof that no read endpoint was missed: one call each, one row each, with the entity
 * from the path and the caller as the actor.
 */
class LAuditReadTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private User $admin;

    private string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();

        $this->admin = User::factory()->create(['user_identifier' => '9000000099']);
        $this->admin->roles()->attach('role_admin_academic');
        $this->adminToken = $this->admin->createToken('api')->plainTextToken;
    }

    /**
     * Path => the action it must leave, and the record id when the path names one.
     *
     * @return array<string, array{string, string, ?string}>
     */
    public static function reads(): array
    {
        return [
            'own identity' => ['/api/v1/auth/me', AuditAction::AUTH_VIEWED, null],
            'student list' => ['/api/v1/students', AuditAction::STUDENT_VIEWED, null],
            'one student' => ['/api/v1/students/std_1153000001', AuditAction::STUDENT_VIEWED, 'std_1153000001'],
            'lecturer list' => ['/api/v1/lecturers', AuditAction::LECTURER_VIEWED, null],
            'one lecturer' => ['/api/v1/lecturers/lec_0415088501', AuditAction::LECTURER_VIEWED, 'lec_0415088501'],
            'course list' => ['/api/v1/courses', AuditAction::COURSE_VIEWED, null],
            'class list' => ['/api/v1/classes', AuditAction::CLASS_VIEWED, null],
            'study programmes' => ['/api/v1/study-programs', AuditAction::STUDY_PROGRAM_VIEWED, null],
            'curricula' => ['/api/v1/curricula', AuditAction::CURRICULUM_VIEWED, null],
            'period list' => ['/api/v1/academic-periods', AuditAction::ACADEMIC_PERIOD_VIEWED, null],
            'running period' => ['/api/v1/academic-periods/active', AuditAction::ACADEMIC_PERIOD_VIEWED, null],
            'audit log itself' => ['/api/v1/audit-logs', AuditAction::AUDIT_LOG_VIEWED, null],
        ];
    }

    #[DataProvider('reads')]
    public function test_a_read_leaves_one_row(string $path, string $action, ?string $recordId): void
    {
        $this->withHeader('Authorization', "Bearer {$this->adminToken}")
            ->getJson($path)
            ->assertOk();

        $rows = DB::table('audit_logs')->where('audit_log_action', $action)->get();

        $this->assertCount(1, $rows, "read of {$path} must leave one row");

        $row = $rows->first();

        $this->assertSame(explode('.', $action)[0], $row->audit_log_entity);
        $this->assertSame($recordId, $row->audit_log_entity_id);
        $this->assertSame($this->admin->user_id, $row->audit_log_user_id);
        $this->assertSame(['query' => []], json_decode($row->audit_log_changes, true));
    }

    public function test_a_student_reading_their_plan_is_recorded(): void
    {
        $student = User::where('user_identifier', '1153000001')->firstOrFail();
        $token = $student->createToken('api')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/krs')
            ->assertOk();

        $row = DB::table('audit_logs')->where('audit_log_action', AuditAction::KRS_VIEWED)->first();

        $this->assertNotNull($row);
        $this->assertSame('krs', $row->audit_log_entity);
        $this->assertSame($student->user_id, $row->audit_log_user_id);
    }

    public function test_search_values_are_not_copied_into_the_row(): void
    {
        $this->withHeader('Authorization', "Bearer {$this->adminToken}")
            ->getJson('/api/v1/students?search=1153000001&studyProgramId=sp_teknik_informatika')
            ->assertOk();

        $payload = (string) DB::table('audit_logs')->value('audit_log_changes');

        $this->assertStringContainsString('search', $payload);
        $this->assertStringNotContainsString('1153000001', $payload);
        $this->assertStringNotContainsString('sp_teknik_informatika', $payload);
    }

    public function test_a_write_does_not_leave_a_view_row(): void
    {
        $this->withHeader('Authorization', "Bearer {$this->adminToken}")
            ->postJson('/api/v1/students', [
                'nim' => '1153000099',
                'fullName' => 'Mahasiswa Catatan',
                'studyProgramId' => 'sp_teknik_informatika',
                'entryYear' => 2026,
                'curriculumId' => 'cur_ti_2025',
            ])
            ->assertStatus(201);

        $this->assertSame(0, DB::table('audit_logs')->where('audit_log_action', 'like', '%.viewed')->count());
    }
}
