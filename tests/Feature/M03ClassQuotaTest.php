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
 * M03 class quota (CR-2026-10 Paket B).
 *
 * A seat is taken at submit, not while the plan is a draft; a full class answers 422
 * naming the course; a class with no quota stays unlimited; and cancelling a
 * validation gives the seats back and returns the plan to its owner.
 */
class M03ClassQuotaTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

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
     * One class for IF101 with the given quota and starting count, and a draft plan
     * holding exactly that class.
     *
     * @return array{krs: string, class: string}
     */
    private function planWithClass(?int $quota, int $enrolled = 0): array
    {
        DB::table('classes')->insert([
            'class_id' => 'cls_kuota',
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 A',
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.101',
            'class_quota' => $quota,
            'class_enrolled_count' => $enrolled,
        ]);

        $student = $this->tokenForIdentifier('1153000001');

        $krsId = $this->withHeader('Authorization', "Bearer {$student}")
            ->getJson('/api/v1/krs')
            ->assertOk()
            ->json('data.krsId');

        $this->withHeader('Authorization', "Bearer {$student}")
            ->postJson("/api/v1/krs/{$krsId}/items", ['classId' => 'cls_kuota'])
            ->assertStatus(201);

        return ['krs' => $krsId, 'class' => 'cls_kuota', 'student' => $student];
    }

    /**
     * The same plan, built without HTTP, for the tests that sign in as the advisor.
     *
     * Sanctum keeps the first resolved user for the rest of a test method, so a method
     * that signs in as the student and then as the advisor would keep answering as the
     * student. Building the rows directly keeps each method to one identity.
     *
     * @return array{krs: string, class: string}
     */
    private function planForAdvisor(?int $quota, int $enrolled, string $status = 'DRAFT'): array
    {
        DB::table('classes')->insert([
            'class_id' => 'cls_kuota',
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 A',
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.101',
            'class_quota' => $quota,
            'class_enrolled_count' => $enrolled,
        ]);

        $student = DB::table('students')->where('student_nim', '1153000001')->first();

        $krsId = 'krs_uji_'.substr(md5((string) mt_rand()), 0, 8);

        DB::table('krs')->insert([
            'krs_id' => $krsId,
            'krs_student_id' => $student->student_id,
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 3,
            'krs_max_sks' => 20,
            'krs_has_above_semester_item' => false,
            'krs_status' => $status,
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_uji_'.substr(md5((string) mt_rand()), 0, 8),
            'krs_item_krs_id' => $krsId,
            'krs_item_class_id' => 'cls_kuota',
            'krs_item_sks' => 3,
        ]);

        return ['krs' => $krsId, 'class' => 'cls_kuota'];
    }

    public function test_the_class_list_shows_the_quota_and_the_taken_seats(): void
    {
        DB::table('classes')->insert([
            'class_id' => 'cls_tampil',
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 A',
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.101',
            'class_quota' => 30,
            'class_enrolled_count' => 4,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier('1153000001'))
            ->getJson('/api/v1/classes')
            ->assertOk()
            ->assertJsonPath('data.0.classQuota', 30)
            ->assertJsonPath('data.0.classEnrolledCount', 4);
    }

    public function test_a_class_without_a_quota_is_unlimited(): void
    {
        DB::table('classes')->insert([
            'class_id' => 'cls_tanpa_batas',
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 A',
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.101',
            'class_quota' => null,
            'class_enrolled_count' => 120,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier('1153000001'))
            ->getJson('/api/v1/classes')
            ->assertOk()
            ->assertJsonPath('data.0.classQuota', null);
    }

    public function test_the_last_seat_is_taken_at_submit(): void
    {
        $plan = $this->planWithClass(quota: 1, enrolled: 0);

        $this->withHeader('Authorization', "Bearer {$plan['student']}")
            ->postJson('/api/v1/krs/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED');

        $this->assertSame(
            1,
            (int) DB::table('classes')->where('class_id', $plan['class'])->value('class_enrolled_count'),
        );
    }

    public function test_a_full_class_is_refused_at_submit_and_the_plan_stays_a_draft(): void
    {
        $plan = $this->planWithClass(quota: 1, enrolled: 1);

        $this->withHeader('Authorization', "Bearer {$plan['student']}")
            ->postJson('/api/v1/krs/submit')
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'items');

        $this->assertSame(
            'DRAFT',
            DB::table('krs')->where('krs_id', $plan['krs'])->value('krs_status'),
        );
        $this->assertSame(
            1,
            (int) DB::table('classes')->where('class_id', $plan['class'])->value('class_enrolled_count'),
        );
    }

    public function test_cancelling_a_validation_gives_the_seat_back(): void
    {
        // Submitted, with its seat already taken by submit.
        $plan = $this->planForAdvisor(quota: 1, enrolled: 1, status: 'SUBMITTED');
        $advisor = $this->tokenForIdentifier('0415088501');

        $this->withHeader('Authorization', "Bearer {$advisor}")
            ->postJson("/api/v1/krs/{$plan['krs']}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', 'VALIDATED');

        $this->assertSame(
            1,
            (int) DB::table('classes')->where('class_id', $plan['class'])->value('class_enrolled_count'),
        );

        $this->withHeader('Authorization', "Bearer {$advisor}")
            ->postJson("/api/v1/krs/{$plan['krs']}/unvalidate")
            ->assertOk()
            ->assertJsonPath('data.status', 'DRAFT');

        $this->assertSame(
            0,
            (int) DB::table('classes')->where('class_id', $plan['class'])->value('class_enrolled_count'),
        );
    }

    public function test_only_a_submitted_plan_can_be_validated(): void
    {
        $plan = $this->planForAdvisor(quota: null, enrolled: 0);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier('0415088501'))
            ->postJson("/api/v1/krs/{$plan['krs']}/validate")
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT');
    }

    public function test_a_student_may_not_validate_their_own_plan(): void
    {
        $plan = $this->planWithClass(quota: null);

        $this->withHeader('Authorization', "Bearer {$plan['student']}")
            ->postJson("/api/v1/krs/{$plan['krs']}/validate")
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_admin_can_open_a_class_with_a_quota(): void
    {
        $admin = User::factory()->create();
        $admin->roles()->attach('role_admin_prodi');

        $this->withHeader('Authorization', 'Bearer '.$admin->createToken('api')->plainTextToken)
            ->postJson('/api/v1/classes', [
                'courseId' => 'crs_IF101',
                'name' => 'IF101 C',
                'lecturerId' => 'lec_0415088501',
                'academicPeriodId' => 'prd_20261',
                'day' => 'SELASA',
                'startTime' => '13:00',
                'endTime' => '15:30',
                'room' => 'R.202',
                'classQuota' => 35,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.classQuota', 35)
            ->assertJsonPath('data.classEnrolledCount', 0);
    }
}
