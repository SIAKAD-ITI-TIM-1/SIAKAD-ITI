<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AuditAction;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Module L — every write endpoint leaves exactly one trace (FR-014, T-10).
 *
 * A row answers who changed what: actor, action, record, and the names of the fields
 * the body carried. Values never travel — a NIM, a full name, and a password stay in
 * their own table. A refused request and a read write nothing, because no state moved.
 */
class LAuditWritesTest extends TestCase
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
     * @param  array<string, mixed>  $body
     */
    private function send(string $method, string $uri, string $token, array $body = []): TestResponse
    {
        $request = $this->withHeader('Authorization', "Bearer {$token}");

        return match ($method) {
            'post' => $request->postJson($uri, $body),
            'put' => $request->putJson($uri, $body),
            'delete' => $request->deleteJson($uri),
            default => $request->getJson($uri),
        };
    }

    /**
     * The single row an action must leave, checked field by field.
     */
    private function rowFor(string $action, string $entity, ?string $entityId, string $actorId): object
    {
        $rows = DB::table('audit_logs')->where('audit_log_action', $action)->get();

        $this->assertCount(1, $rows, "action {$action} must leave exactly one row");

        $row = $rows->first();

        $this->assertSame($entity, $row->audit_log_entity);
        $this->assertSame($entityId, $row->audit_log_entity_id);
        $this->assertSame($actorId, $row->audit_log_user_id);
        $this->assertNotNull($row->audit_log_ip);
        $this->assertNotNull($row->audit_log_created_at);

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function changes(object $row): array
    {
        return json_decode($row->audit_log_changes, true);
    }

    private function insertClass(string $id, string $courseId = 'crs_IF101', string $periodId = 'prd_20261'): string
    {
        DB::table('classes')->insert([
            'class_id' => $id,
            'class_course_id' => $courseId,
            'class_academic_period_id' => $periodId,
            'class_name' => 'Kelas '.$id,
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'Ruang 301',
        ]);

        return $id;
    }

    public function test_a_student_create_update_and_delete_leaves_one_row_each(): void
    {
        $created = $this->send('post', '/api/v1/students', $this->adminToken, [
            'nim' => '1153000099',
            'fullName' => 'Mahasiswa Catatan',
            'studyProgramId' => 'sp_teknik_informatika',
            'entryYear' => 2026,
            'curriculumId' => 'cur_ti_2025',
        ])->assertStatus(201);

        $studentId = $created->json('data.studentId');

        $row = $this->rowFor(AuditAction::STUDENT_CREATED, 'student', $studentId, $this->admin->user_id);
        $this->assertSame(
            ['fields' => ['nim', 'fullName', 'studyProgramId', 'entryYear', 'curriculumId']],
            $this->changes($row),
        );

        $this->send('put', "/api/v1/students/{$studentId}", $this->adminToken, [
            'fullName' => 'Mahasiswa Catatan Diperbarui',
            'studyProgramId' => 'sp_teknik_informatika',
            'entryYear' => 2026,
            'curriculumId' => 'cur_ti_2025',
            'status' => 'ACTIVE',
        ])->assertOk();

        $this->rowFor(AuditAction::STUDENT_UPDATED, 'student', $studentId, $this->admin->user_id);

        $this->send('delete', "/api/v1/students/{$studentId}", $this->adminToken)->assertNoContent();

        $this->rowFor(AuditAction::STUDENT_DELETED, 'student', $studentId, $this->admin->user_id);
    }

    public function test_a_lecturer_create_update_and_delete_leaves_one_row_each(): void
    {
        $created = $this->send('post', '/api/v1/lecturers', $this->adminToken, [
            'nidn' => '0415088599',
            'fullName' => 'Dosen Catatan',
            'unitId' => '55201',
            'status' => 'AKTIF',
        ])->assertStatus(201);

        $lecturerId = $created->json('data.lecturerId');

        $this->rowFor(AuditAction::LECTURER_CREATED, 'lecturer', $lecturerId, $this->admin->user_id);

        $this->send('put', "/api/v1/lecturers/{$lecturerId}", $this->adminToken, [
            'nidn' => '0415088599',
            'fullName' => 'Dosen Catatan Diperbarui',
            'unitId' => '55201',
            'status' => 'AKTIF',
        ])->assertOk();

        $this->rowFor(AuditAction::LECTURER_UPDATED, 'lecturer', $lecturerId, $this->admin->user_id);

        $this->send('delete', "/api/v1/lecturers/{$lecturerId}", $this->adminToken)->assertNoContent();

        $this->rowFor(AuditAction::LECTURER_DELETED, 'lecturer', $lecturerId, $this->admin->user_id);
    }

    public function test_course_and_class_writes_leave_one_row_each(): void
    {
        $created = $this->send('post', '/api/v1/courses', $this->adminToken, [
            'code' => 'IF401',
            'name' => 'Rekayasa Perangkat Lunak',
            'credits' => 3,
            'semester' => 5,
            'type' => 'WAJIB',
            'curriculumId' => 'cur_ti_2025',
        ])->assertStatus(201);

        $courseId = $created->json('data.courseId');

        $this->rowFor(AuditAction::COURSE_CREATED, 'course', $courseId, $this->admin->user_id);

        $this->send('put', "/api/v1/courses/{$courseId}", $this->adminToken, [
            'code' => 'IF401',
            'name' => 'Rekayasa Perangkat Lunak Lanjut',
            'credits' => 3,
            'semester' => 5,
            'type' => 'WAJIB',
            'curriculumId' => 'cur_ti_2025',
        ])->assertOk();

        $this->rowFor(AuditAction::COURSE_UPDATED, 'course', $courseId, $this->admin->user_id);

        $class = $this->send('post', '/api/v1/classes', $this->adminToken, [
            'courseId' => 'crs_IF101',
            'name' => 'IF101 A',
            'lecturerId' => 'lec_0415088501',
            'academicPeriodId' => 'prd_20261',
            'day' => 'SENIN',
            'startTime' => '08:00',
            'endTime' => '10:30',
            'room' => 'Ruang 301',
        ])->assertStatus(201);

        $classId = $class->json('data.classId');

        $this->rowFor(AuditAction::CLASS_CREATED, 'class', $classId, $this->admin->user_id);

        $this->send('delete', "/api/v1/classes/{$classId}", $this->adminToken)->assertNoContent();
        $this->rowFor(AuditAction::CLASS_DELETED, 'class', $classId, $this->admin->user_id);

        $this->send('delete', "/api/v1/courses/{$courseId}", $this->adminToken)->assertNoContent();
        $this->rowFor(AuditAction::COURSE_DELETED, 'course', $courseId, $this->admin->user_id);

        $this->assertSame(5, DB::table('audit_logs')->count());
    }

    public function test_updating_the_academic_period_is_recorded(): void
    {
        $this->send('put', '/api/v1/academic-periods/prd_20261', $this->adminToken, [
            'name' => '2026/2027 Ganjil',
            'type' => 'GANJIL',
            'isActive' => true,
            'isKrsPhase' => false,
            'krsRegularDeadline' => '2026-09-10T23:59:59Z',
            'krsMbkmDeadline' => '2026-09-17T23:59:59Z',
            'startDate' => '2026-09-01',
            'endDate' => '2027-01-31',
        ])->assertOk();

        $this->rowFor(AuditAction::ACADEMIC_PERIOD_UPDATED, 'academic_period', 'prd_20261', $this->admin->user_id);
    }

    public function test_the_study_plan_records_an_item_being_added_and_removed(): void
    {
        $student = User::where('user_identifier', '1153000001')->firstOrFail();
        $token = $student->createToken('api')->plainTextToken;

        $krsId = $this->send('get', '/api/v1/krs', $token)->assertOk()->json('data.krsId');

        // Opening the draft is a read, so it is filed as one and not as a change.
        $this->assertSame(
            1,
            DB::table('audit_logs')->where('audit_log_action', AuditAction::KRS_VIEWED)->count(),
        );

        $classId = $this->insertClass('cls_catatan');

        $itemId = $this->send('post', "/api/v1/krs/{$krsId}/items", $token, ['classId' => $classId])
            ->assertStatus(201)
            ->json('data.krsItemId');

        $row = $this->rowFor(AuditAction::KRS_ITEM_ADDED, 'krs', $krsId, $student->user_id);
        $this->assertSame(
            ['fields' => ['classId'], 'details' => ['krsItemId' => $itemId, 'classId' => $classId]],
            $this->changes($row),
        );

        $this->send('delete', "/api/v1/krs/{$krsId}/items/{$itemId}", $token)->assertNoContent();

        $row = $this->rowFor(AuditAction::KRS_ITEM_REMOVED, 'krs', $krsId, $student->user_id);
        $this->assertSame(['fields' => [], 'details' => ['krsItemId' => $itemId]], $this->changes($row));
    }

    public function test_the_study_plan_records_a_submission(): void
    {
        $student = User::where('user_identifier', '1153000001')->firstOrFail();
        $token = $student->createToken('api')->plainTextToken;

        $krsId = $this->send('get', '/api/v1/krs', $token)->assertOk()->json('data.krsId');

        $this->send('post', "/api/v1/krs/{$krsId}/items", $token, ['classId' => $this->insertClass('cls_catatan')])
            ->assertStatus(201);

        $this->send('post', '/api/v1/krs/submit', $token)->assertOk();

        $this->rowFor(AuditAction::KRS_SUBMITTED, 'krs', $krsId, $student->user_id);
    }

    public function test_signing_out_is_recorded_with_the_actor(): void
    {
        $student = User::where('user_identifier', '1153000001')->firstOrFail();
        $token = $student->createToken('api')->plainTextToken;

        $this->send('post', '/api/v1/auth/logout', $token)->assertNoContent();

        $this->rowFor(AuditAction::LOGGED_OUT, 'auth', $student->user_id, $student->user_id);
    }

    public function test_the_payload_keeps_field_names_and_no_values(): void
    {
        $this->send('post', '/api/v1/students', $this->adminToken, [
            'nim' => '1153000099',
            'fullName' => 'Mahasiswa Catatan',
            'studyProgramId' => 'sp_teknik_informatika',
            'entryYear' => 2026,
            'curriculumId' => 'cur_ti_2025',
            'password' => self::DEMO_PASSWORD,
        ])->assertStatus(201);

        $payload = (string) DB::table('audit_logs')->value('audit_log_changes');

        $this->assertStringContainsString('"fields"', $payload);
        $this->assertStringNotContainsString('1153000099', $payload);
        $this->assertStringNotContainsString('Mahasiswa Catatan', $payload);
        $this->assertStringNotContainsString(self::DEMO_PASSWORD, $payload);
    }

    public function test_a_refused_write_leaves_no_row(): void
    {
        $student = User::where('user_identifier', '1153000001')->firstOrFail();
        $token = $student->createToken('api')->plainTextToken;

        // A student may read their own record, never write someone else's.
        $this->send('post', '/api/v1/students', $token, ['nim' => '1153000099'])
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_a_broken_body_leaves_no_row(): void
    {
        $this->send('post', '/api/v1/students', $this->adminToken, ['nim' => '1153000099'])
            ->assertStatus(422);

        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_a_read_is_filed_as_a_view_and_not_as_a_change(): void
    {
        $this->send('get', '/api/v1/students', $this->adminToken)->assertOk();

        $row = $this->rowFor(AuditAction::STUDENT_VIEWED, 'student', null, $this->admin->user_id);
        $this->assertSame(['query' => []], $this->changes($row));

        // One row, and it is the view: a read never looks like a change.
        $this->assertSame(1, DB::table('audit_logs')->count());
    }
}
