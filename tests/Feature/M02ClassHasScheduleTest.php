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
 * The `hasSchedule` filter on GET /classes (issue #143).
 *
 * Until the meeting table existed the parameter had nothing to read, so a request that
 * sent it silently received the unfiltered list. Now it narrows for real: `true` keeps
 * the classes a timetable has been made for, `false` the ones still waiting, and a
 * value that is not a boolean answers 422 naming the parameter.
 */
class M02ClassHasScheduleTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();

        DB::table('classes')->insert([
            [
                'class_id' => 'cls_terjadwal',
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
                'class_id' => 'cls_belum',
                'class_course_id' => 'crs_IF101',
                'class_academic_period_id' => 'prd_20261',
                'class_name' => 'IF101 B',
                'class_lecturer_id' => 'lec_0415088501',
                'class_day' => 'SELASA',
                'class_start_time' => '13:00',
                'class_end_time' => '15:30',
                'class_room' => 'R.302',
                'class_system' => 'REGULER',
            ],
        ]);

        DB::table('schedules')->insert([
            'schedule_id' => 'sch_terjadwal',
            'schedule_class_id' => 'cls_terjadwal',
            'schedule_meeting_number' => 1,
            'schedule_date' => '2026-09-07',
            'schedule_start' => '08:00',
            'schedule_end' => '10:30',
            'schedule_type' => 'KULIAH',
            'schedule_topic' => 'Kontrak kuliah',
            'schedule_room' => 'R.301',
        ]);
    }

    private function token(): string
    {
        return User::where('user_identifier', '9000000001')->firstOrFail()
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
        return array_map(fn (array $row) => $row['classId'], $response->json('data'));
    }

    public function test_true_keeps_the_classes_that_already_have_a_meeting(): void
    {
        $response = $this->fetch($this->token(), 'hasSchedule=true');

        $response->assertStatus(200);

        $this->assertSame(['cls_terjadwal'], $this->classIds($response));
    }

    public function test_false_keeps_the_classes_still_waiting_for_a_timetable(): void
    {
        $response = $this->fetch($this->token(), 'hasSchedule=false');

        $response->assertStatus(200);

        $this->assertSame(['cls_belum'], $this->classIds($response));
    }

    public function test_without_the_parameter_both_classes_come_back(): void
    {
        $response = $this->fetch($this->token(), 'limit=100');

        $response->assertStatus(200);

        $ids = $this->classIds($response);
        sort($ids);

        $this->assertSame(['cls_belum', 'cls_terjadwal'], $ids);
    }

    public function test_a_value_that_is_not_a_boolean_is_refused(): void
    {
        $this->fetch($this->token(), 'hasSchedule=yes')
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'hasSchedule');
    }
}
