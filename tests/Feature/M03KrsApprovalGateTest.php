<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M03 KRS — the two gates the advisor approval unlocks.
 *
 * A plan holding a course from a semester above the student's own cannot be submitted
 * before the advisor approves it (BR-031, answered 409 STATE_CONFLICT), and a class from
 * the other NRP half is refused in the first four semesters (BR-030, answered 422)
 * unless that same approval is already on the plan.
 */
class M03KrsApprovalGateTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    protected function setUp(): void
    {
        parent::setUp();

        // The demo period closes its KRS window on 7 December 2026; a fixed clock keeps
        // these tests about the approval gate instead of the calendar.
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));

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
     * One class for the given course, optionally carrying a parallel code.
     */
    private function classRow(string $classId, string $courseId, ?string $parallelCode = null): void
    {
        DB::table('classes')->insert([
            'class_id' => $classId,
            'class_course_id' => $courseId,
            'class_academic_period_id' => 'prd_20261',
            'class_name' => $classId,
            'class_parallel_code' => $parallelCode,
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.101',
        ]);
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

    /**
     * A stored plan holding one course from semester 4 while the student sits in
     * semester 3, which is what BR-031 speaks about.
     *
     * @return array{krs: string}
     */
    private function planWithAboveSemesterCourse(bool $approved): array
    {
        $student = DB::table('students')->where('student_nim', '1153000001')->first();

        $this->classRow('cls_atas', 'crs_IF301');

        DB::table('krs')->insert([
            'krs_id' => 'krs_gate',
            'krs_student_id' => $student->student_id,
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 3,
            'krs_max_sks' => 20,
            'krs_has_above_semester_item' => true,
            'krs_advisor_approved_by' => $approved ? 'lec_0415088501' : null,
            'krs_advisor_approved_at' => $approved ? now() : null,
            'krs_status' => 'DRAFT',
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_atas',
            'krs_item_krs_id' => 'krs_gate',
            'krs_item_class_id' => 'cls_atas',
            'krs_item_sks' => 3,
        ]);

        return ['krs' => 'krs_gate'];
    }

    private function submit(string $token): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/krs/submit');
    }

    public function test_a_plan_from_a_higher_semester_cannot_be_submitted_before_the_approval(): void
    {
        $plan = $this->planWithAboveSemesterCourse(approved: false);

        $this->submit($this->tokenForIdentifier('1153000001'))
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT')
            ->assertJsonPath('message', 'KRS memuat mata kuliah semester atas yang belum disetujui pembimbing akademik');

        $this->assertSame('DRAFT', DB::table('krs')->where('krs_id', $plan['krs'])->value('krs_status'));
        $this->assertSame(0, (int) DB::table('classes')->where('class_id', 'cls_atas')->value('class_enrolled_count'));
    }

    public function test_the_same_plan_is_submitted_once_the_advisor_approved_it(): void
    {
        $this->planWithAboveSemesterCourse(approved: true);

        $this->submit($this->tokenForIdentifier('1153000001'))
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED');

        $this->assertSame(1, (int) DB::table('classes')->where('class_id', 'cls_atas')->value('class_enrolled_count'));
    }

    public function test_a_plan_without_an_above_semester_course_needs_no_approval(): void
    {
        $student = DB::table('students')->where('student_nim', '1153000001')->first();

        $this->classRow('cls_biasa', 'crs_IF202');

        DB::table('krs')->insert([
            'krs_id' => 'krs_biasa',
            'krs_student_id' => $student->student_id,
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 3,
            'krs_max_sks' => 20,
            'krs_has_above_semester_item' => false,
            'krs_status' => 'DRAFT',
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_biasa',
            'krs_item_krs_id' => 'krs_biasa',
            'krs_item_class_id' => 'cls_biasa',
            'krs_item_sks' => 3,
        ]);

        $this->submit($this->tokenForIdentifier('1153000001'))
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED');
    }

    public function test_a_class_from_the_other_nrp_half_is_refused(): void
    {
        // The demo student's NIM ends in 1: an odd number, so the half is A.
        $this->classRow('cls_paruh_b', 'crs_IF202', 'B');

        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->addItem($token, $krsId, 'cls_paruh_b')
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'classId');

        $this->assertSame(0, DB::table('krs_items')->count());
    }

    public function test_the_matching_half_is_accepted(): void
    {
        $this->classRow('cls_paruh_a', 'crs_IF202', 'A');

        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->addItem($token, $krsId, 'cls_paruh_a')
            ->assertStatus(201)
            ->assertJsonPath('data.totalCredits', 3);
    }

    public function test_the_other_half_is_accepted_once_the_advisor_approved_the_plan(): void
    {
        $this->classRow('cls_paruh_b', 'crs_IF202', 'B');

        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        DB::table('krs')->where('krs_id', $krsId)->update([
            'krs_advisor_approved_by' => 'lec_0415088501',
            'krs_advisor_approved_at' => now(),
        ]);

        $this->addItem($token, $krsId, 'cls_paruh_b')
            ->assertStatus(201)
            ->assertJsonPath('data.totalCredits', 3);
    }

    public function test_from_the_fifth_semester_the_half_does_not_matter(): void
    {
        DB::table('students')->where('student_nim', '1153000001')->update(['student_entry_year' => 2023]);
        $this->classRow('cls_paruh_b', 'crs_IF202', 'B');

        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->addItem($token, $krsId, 'cls_paruh_b')
            ->assertStatus(201)
            ->assertJsonPath('data.totalCredits', 3);
    }

    public function test_a_class_without_a_parallel_code_is_outside_the_rule(): void
    {
        $this->classRow('cls_tanpa_paruh', 'crs_IF202');

        $token = $this->tokenForIdentifier('1153000001');
        $krsId = $this->openPlan($token);

        $this->addItem($token, $krsId, 'cls_tanpa_paruh')
            ->assertStatus(201)
            ->assertJsonPath('data.totalCredits', 3);
    }

    public function test_the_parity_gate_reads_the_half_of_a_class_opened_through_the_api(): void
    {
        // Issue #176 end to end: the half is written by POST /classes, so the row the gate
        // reads is one the endpoint produced. One account holds both roles, because the
        // token guard remembers a single identity per test.
        $user = User::factory()->create();
        $user->roles()->attach(['role_admin_prodi', 'role_student']);

        DB::table('students')->insert([
            'student_id' => 'std_uji',
            'student_user_id' => $user->user_id,
            'student_nim' => '1153000077',
            'student_full_name' => 'Mahasiswa Uji',
            'student_study_program_id' => 'sp_teknik_informatika',
            'student_curriculum_id' => 'cur_ti_2025',
            'student_entry_year' => 2025,
            'student_status' => 'AKTIF',
        ]);

        $token = $user->createToken('api')->plainTextToken;

        $classId = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/classes', [
                'courseId' => 'crs_IF202',
                'name' => 'IF202 PARUH',
                'lecturerId' => 'lec_0415088501',
                'academicPeriodId' => 'prd_20261',
                'day' => 'RABU',
                'startTime' => '08:00',
                'endTime' => '10:30',
                'room' => 'R.105',
                'classParallelCode' => 'B',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.classParallelCode', 'B')
            ->json('data.classId');

        // The NIM ends in 7: odd, so this student belongs to half A and B is the other one.
        $krsId = $this->openPlan($token);

        $this->addItem($token, $krsId, $classId)
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'classId');

        $this->assertSame(0, DB::table('krs_items')->count());
    }
}
