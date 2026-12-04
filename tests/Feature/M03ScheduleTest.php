<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ScheduleService;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The timetable (T-18).
 *
 * The contract gives GET /schedules no parameter, so the endpoint narrows by role: a
 * student reads the meetings of the classes on their own plan, a lecturer or advisor
 * the classes they teach, and the academic administrator the whole running period.
 * The clash rule the same task names (a shared room, a shared lecturer, or a second
 * meeting of one class at an overlapping hour) sits in ScheduleService, because the
 * contract has no endpoint that writes a meeting yet.
 */
class M03ScheduleTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    /** Token of a lecturer who teaches IF101 B and holds no other role. */
    private string $otherLecturerToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();

        $this->otherLecturerToken = $this->buildTimetable();
    }

    /**
     * Three classes of IF101 in the running period with two meetings on the first and
     * one on the second, plus the draft plan the demo student made.
     */
    private function buildTimetable(): string
    {
        $other = User::factory()->create();
        $other->roles()->attach('role_lecturer');

        DB::table('lecturers')->insert([
            'lecturer_id' => 'lec_9000000009',
            'lecturer_user_id' => $other->user_id,
            'lecturer_nidn' => '9000000009',
            'lecturer_full_name' => 'Dosen Kedua',
            'lecturer_unit_id' => '55201',
            'lecturer_status' => 'AKTIF',
        ]);

        DB::table('classes')->insert([
            [
                'class_id' => 'cls_a',
                'class_course_id' => 'crs_IF101',
                'class_academic_period_id' => 'prd_20261',
                'class_name' => 'IF101 A',
                'class_lecturer_id' => 'lec_0415088501',
                'class_day' => 'SENIN',
                'class_start_time' => '08:00',
                'class_end_time' => '10:30',
                'class_room' => 'R.301',
                'class_system' => 'REGULER',
            ],
            [
                'class_id' => 'cls_b',
                'class_course_id' => 'crs_IF101',
                'class_academic_period_id' => 'prd_20261',
                'class_name' => 'IF101 B',
                'class_lecturer_id' => 'lec_9000000009',
                'class_day' => 'SELASA',
                'class_start_time' => '13:00',
                'class_end_time' => '15:30',
                'class_room' => 'R.302',
                'class_system' => 'REGULER',
            ],
            [
                'class_id' => 'cls_c',
                'class_course_id' => 'crs_IF101',
                'class_academic_period_id' => 'prd_20261',
                'class_name' => 'IF101 C',
                'class_lecturer_id' => 'lec_0415088501',
                'class_day' => 'RABU',
                'class_start_time' => '08:00',
                'class_end_time' => '10:30',
                'class_room' => 'R.303',
                'class_system' => 'REGULER',
            ],
        ]);

        DB::table('schedules')->insert([
            [
                'schedule_id' => 'sch_a1',
                'schedule_class_id' => 'cls_a',
                'schedule_meeting_number' => 1,
                'schedule_date' => '2026-09-07',
                'schedule_start' => '08:00',
                'schedule_end' => '10:30',
                'schedule_type' => 'KULIAH',
                'schedule_topic' => 'Kontrak kuliah',
                'schedule_room' => 'R.301',
            ],
            [
                'schedule_id' => 'sch_a2',
                'schedule_class_id' => 'cls_a',
                'schedule_meeting_number' => 2,
                'schedule_date' => '2026-09-14',
                'schedule_start' => '08:00',
                'schedule_end' => '10:30',
                'schedule_type' => 'KULIAH',
                'schedule_topic' => 'Basis data relasional',
                'schedule_room' => 'R.301',
            ],
            [
                'schedule_id' => 'sch_b1',
                'schedule_class_id' => 'cls_b',
                'schedule_meeting_number' => 1,
                'schedule_date' => '2026-09-08',
                'schedule_start' => '13:00',
                'schedule_end' => '15:30',
                'schedule_type' => 'KULIAH',
                'schedule_topic' => 'Pengenalan',
                'schedule_room' => 'R.302',
            ],
        ]);

        DB::table('krs')->insert([
            'krs_id' => 'krs_budi',
            'krs_student_id' => 'std_1153000001',
            'krs_academic_period_id' => 'prd_20261',
            'krs_status' => 'DRAFT',
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_budi',
            'krs_item_krs_id' => 'krs_budi',
            'krs_item_class_id' => 'cls_a',
            'krs_item_sks' => 3,
        ]);

        return $other->createToken('api')->plainTextToken;
    }

    private function tokenForIdentifier(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()
            ->createToken('api')->plainTextToken;
    }

    private function fetch(string $token): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/schedules');
    }

    /**
     * @return list<string>
     */
    private function scheduleIds(TestResponse $response): array
    {
        return array_map(
            fn (array $row) => $row['scheduleId'],
            $response->json('data'),
        );
    }

    public function test_a_student_reads_the_meetings_of_the_classes_on_their_own_plan(): void
    {
        $response = $this->fetch($this->tokenForIdentifier('1153000001'));

        $response->assertStatus(200)
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonPath('data.0.courseCode', 'IF101')
            ->assertJsonPath('data.0.room', 'R.301')
            ->assertJsonPath('data.0.startTime', '08:00')
            ->assertJsonPath('data.0.lecturerName', 'Ahmad Fauzi');

        $this->assertSame(['sch_a1', 'sch_a2'], $this->scheduleIds($response));
    }

    public function test_a_student_without_a_plan_reads_an_empty_timetable(): void
    {
        $response = $this->fetch($this->tokenForIdentifier('1153000002'));

        $response->assertStatus(200)
            ->assertJsonPath('meta.totalItems', 0);

        $this->assertSame([], $this->scheduleIds($response));
    }

    public function test_a_lecturer_reads_only_the_classes_they_teach(): void
    {
        $response = $this->fetch($this->tokenForIdentifier('0415088501'));

        $response->assertStatus(200);

        $this->assertSame(['sch_a1', 'sch_a2'], $this->scheduleIds($response));
    }

    public function test_an_academic_advisor_reads_the_classes_they_teach(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach('role_academic_advisor');

        DB::table('lecturers')->insert([
            'lecturer_id' => 'lec_9000000010',
            'lecturer_user_id' => $user->user_id,
            'lecturer_nidn' => '9000000010',
            'lecturer_full_name' => 'Pembimbing Akademik',
            'lecturer_unit_id' => '55201',
            'lecturer_status' => 'AKTIF',
        ]);

        DB::table('classes')->insert([
            'class_id' => 'cls_bimbingan',
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 D',
            'class_lecturer_id' => 'lec_9000000010',
            'class_day' => 'KAMIS',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.304',
            'class_system' => 'REGULER',
        ]);

        DB::table('schedules')->insert([
            'schedule_id' => 'sch_d1',
            'schedule_class_id' => 'cls_bimbingan',
            'schedule_meeting_number' => 1,
            'schedule_date' => '2026-09-10',
            'schedule_start' => '08:00',
            'schedule_end' => '10:30',
            'schedule_type' => 'KULIAH',
            'schedule_topic' => 'Bimbingan awal',
            'schedule_room' => 'R.304',
        ]);

        $response = $this->fetch($user->createToken('api')->plainTextToken);

        $response->assertStatus(200);

        $this->assertSame(['sch_d1'], $this->scheduleIds($response));
    }

    public function test_the_academic_administrator_reads_the_whole_running_period(): void
    {
        $response = $this->fetch($this->tokenForIdentifier('9000000001'));

        $response->assertStatus(200)
            ->assertJsonPath('meta.totalItems', 3);

        // Ordered by the day the meeting happens, not by the class it belongs to.
        $this->assertSame(['sch_a1', 'sch_b1', 'sch_a2'], $this->scheduleIds($response));
    }

    public function test_a_role_the_contract_does_not_name_is_refused(): void
    {
        $this->fetch($this->tokenForIdentifier('9000000003'))
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson('/api/v1/schedules')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_a_shared_room_at_an_overlapping_hour_is_a_clash(): void
    {
        $conflicts = app(ScheduleService::class)
            ->conflicts('cls_c', '2026-09-07', '09:00', '11:00', 'R.301');

        $this->assertSame(['sch_a1'], array_column($conflicts, 'scheduleId'));
    }

    public function test_a_shared_lecturer_in_another_room_is_a_clash(): void
    {
        $conflicts = app(ScheduleService::class)
            ->conflicts('cls_c', '2026-09-07', '09:00', '11:00', 'R.999');

        $this->assertSame(['sch_a1'], array_column($conflicts, 'scheduleId'));
    }

    public function test_meetings_that_only_touch_or_sit_on_another_day_are_not_a_clash(): void
    {
        $service = app(ScheduleService::class);

        // The room is free again at 10:30, the lecturer teaches no one else that day,
        // and cls_c has no meeting at all.
        $this->assertSame([], $service->conflicts('cls_c', '2026-09-07', '10:30', '12:00', 'R.301'));

        // R.301 is used on the seventh only.
        $this->assertSame([], $service->conflicts('cls_c', '2026-09-08', '09:00', '11:00', 'R.301'));
    }
}
