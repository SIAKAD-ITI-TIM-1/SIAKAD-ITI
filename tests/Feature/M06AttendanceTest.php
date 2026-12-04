<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M06 — attendance per meeting (FR-T1-011, ERD T15).
 *
 * The contract has no endpoint that creates a meeting or a row, so the sheet is opened from the
 * read: a recorder asks for one meeting and the rows for the students on that class's plan appear,
 * ALPA with `recorded_by` null. These tests hold that, the write, and the narrowing — a student
 * reads their own record only, a lecturer their classes, an administrator their programmes.
 */
class M06AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private const STUDENT = '1153000001';

    private const OTHER_STUDENT = '1153000002';

    private const LECTURER = '0415088501';

    private const ADMIN = '9000000001';

    private const PERIOD = 'prd_20261';

    private const CLASS_ID = 'cls_absensi';

    private const OTHER_CLASS_ID = 'cls_absensi_lain';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();

        $this->classWith(self::CLASS_ID, 'crs_IF101', 'IF101 ABSENSI', 'lec_'.self::LECTURER);

        // A second lecturer, with the account behind the record: the class points at the record,
        // so both have to exist before the class does.
        $other = User::factory()->create(['user_identifier' => '9000000009']);
        $other->roles()->attach('role_lecturer');

        DB::table('lecturers')->insert([
            'lecturer_id' => 'lec_9000000009',
            'lecturer_user_id' => $other->user_id,
            'lecturer_nidn' => '9000000009',
            'lecturer_full_name' => 'Dosen Lain',
            'lecturer_unit_id' => '57201',
            'lecturer_status' => 'AKTIF',
        ]);

        $this->classWith(self::OTHER_CLASS_ID, 'crs_SI101', 'SI101 ABSENSI', 'lec_9000000009');

        $this->plan(self::STUDENT);
        $this->plan(self::OTHER_STUDENT);

        $this->meeting('sch_absensi_1', 1, '2026-09-07');
        $this->meeting('sch_absensi_2', 2, '2026-09-14');
    }

    public function test_a_lecturer_opens_the_sheet_of_one_meeting(): void
    {
        $response = $this->usingToken($this->tokenOf(self::LECTURER))
            ->getJson('/api/v1/attendances?classId='.self::CLASS_ID.'&meetingNumber=1');

        $response->assertOk()
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonPath('data.0.status', 'ALPA')
            ->assertJsonPath('data.0.meetingNumber', 1)
            ->assertJsonPath('data.0.date', '2026-09-07')
            ->assertJsonPath('data.0.recordedBy', null)
            ->assertJsonPath('data.1.recordedBy', null);
    }

    public function test_opening_the_same_meeting_twice_does_not_double_the_rows(): void
    {
        $token = $this->tokenOf(self::LECTURER);
        $uri = '/api/v1/attendances?classId='.self::CLASS_ID.'&meetingNumber=1';

        $this->usingToken($token)->getJson($uri)->assertOk();
        $this->usingToken($token)->getJson($uri)->assertOk()->assertJsonPath('meta.totalItems', 2);

        $this->assertSame(2, DB::table('attendances')->count());
    }

    public function test_a_status_is_recorded_with_who_wrote_it(): void
    {
        $attendanceId = $this->firstAttendance(self::LECTURER);

        $response = $this->usingToken($this->tokenOf(self::LECTURER))
            ->putJson('/api/v1/attendances/'.$attendanceId, ['status' => 'HADIR', 'note' => 'Datang tepat waktu']);

        $response->assertOk()
            ->assertJsonPath('data.status', 'HADIR')
            ->assertJsonPath('data.note', 'Datang tepat waktu')
            ->assertJsonPath('data.recordedBy', 'usr_'.self::LECTURER);

        $row = DB::table('attendances')->where('attendance_id', $attendanceId)->first();

        $this->assertSame('HADIR', $row->attendance_status);
        $this->assertNotNull($row->attendance_recorded_at);
    }

    public function test_a_status_outside_the_enum_is_refused_by_name(): void
    {
        $attendanceId = $this->firstAttendance(self::LECTURER);

        $this->usingToken($this->tokenOf(self::LECTURER))
            ->putJson('/api/v1/attendances/'.$attendanceId, ['status' => 'TELAT'])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'status');
    }

    public function test_another_lecturer_cannot_write_this_class(): void
    {
        $attendanceId = $this->firstAttendance(self::LECTURER);

        $this->usingToken($this->tokenOf('9000000009'))
            ->putJson('/api/v1/attendances/'.$attendanceId, ['status' => 'HADIR'])
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_unknown_attendance_is_not_found(): void
    {
        $this->usingToken($this->tokenOf(self::LECTURER))
            ->putJson('/api/v1/attendances/att_tidak_ada', ['status' => 'HADIR'])
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_student_reads_their_own_record_only(): void
    {
        $this->firstAttendance(self::LECTURER);

        $response = $this->usingToken($this->tokenOf(self::STUDENT))
            ->getJson('/api/v1/attendances');

        $response->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.studentId', 'std_'.self::STUDENT);
    }

    public function test_a_student_does_not_open_the_sheet(): void
    {
        // Nobody opened meeting 2 yet: asking for it as a student must not create the rows.
        $this->usingToken($this->tokenOf(self::STUDENT))
            ->getJson('/api/v1/attendances?classId='.self::CLASS_ID.'&meetingNumber=2')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 0);

        $this->assertSame(0, DB::table('attendances')->count());
    }

    public function test_an_administrator_reads_the_rows_of_their_programme(): void
    {
        $this->firstAttendance(self::LECTURER);

        $this->usingToken($this->tokenOf(self::ADMIN))
            ->getJson('/api/v1/attendances')
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2);
    }

    /**
     * The id of a row the lecturer opened, taken the way the page would: open the meeting, read it.
     */
    private function firstAttendance(string $identifier): string
    {
        $response = $this->usingToken($this->tokenOf($identifier))
            ->getJson('/api/v1/attendances?classId='.self::CLASS_ID.'&meetingNumber=1');

        $response->assertOk();

        return $response->json('data.0.attendanceId');
    }

    private function classWith(string $classId, string $courseId, string $name, string $lecturerId): void
    {
        DB::table('classes')->insert([
            'class_id' => $classId,
            'class_course_id' => $courseId,
            'class_academic_period_id' => self::PERIOD,
            'class_name' => $name,
            'class_lecturer_id' => $lecturerId,
            'class_day' => 'SENIN',
            'class_start_time' => '07:00',
            'class_end_time' => '08:40',
            'class_room' => 'R.601',
            'class_system' => 'REGULER',
        ]);
    }

    private function plan(string $nim): void
    {
        DB::table('krs')->insert([
            'krs_id' => 'krs_'.$nim,
            'krs_student_id' => 'std_'.$nim,
            'krs_academic_period_id' => self::PERIOD,
            'krs_total_sks' => 3,
            'krs_max_sks' => 20,
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_'.$nim,
            'krs_item_krs_id' => 'krs_'.$nim,
            'krs_item_class_id' => self::CLASS_ID,
            'krs_item_sks' => 3,
        ]);
    }

    private function meeting(string $scheduleId, int $number, string $date): void
    {
        DB::table('schedules')->insert([
            'schedule_id' => $scheduleId,
            'schedule_class_id' => self::CLASS_ID,
            'schedule_meeting_number' => $number,
            'schedule_date' => $date,
            'schedule_start' => '07:00',
            'schedule_end' => '08:40',
            'schedule_type' => 'KULIAH',
            'schedule_topic' => 'Pertemuan '.$number,
            'schedule_room' => 'R.601',
        ]);
    }

    private function tokenOf(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()
            ->createToken('api')->plainTextToken;
    }

    private function usingToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }
}
