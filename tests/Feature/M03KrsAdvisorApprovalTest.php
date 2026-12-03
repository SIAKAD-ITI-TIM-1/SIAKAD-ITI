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
 * M03 KRS — the advisor's decision on a plan that needs permission.
 *
 * One decision covers both rules the endpoint serves: a course from a semester above
 * the student's own (BR-031) and a class outside the NRP parity in the first four
 * semesters (BR-030). An approval records who and when, a rejection takes an earlier
 * approval away again, and a plan that is already validated cannot be decided.
 */
class M03KrsAdvisorApprovalTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private const ADVISOR = '0415088501';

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
     * A plan for the demo student holding one class, written straight into the tables
     * so a method that signs in as the advisor keeps one identity: Sanctum keeps the
     * user it resolved first for the rest of a test method.
     *
     * @return array{krs: string}
     */
    private function plan(string $status = 'DRAFT'): array
    {
        $student = DB::table('students')->where('student_nim', '1153000001')->first();

        DB::table('classes')->insert([
            'class_id' => 'cls_izin',
            'class_course_id' => 'crs_IF301',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF301 A',
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'R.101',
        ]);

        DB::table('krs')->insert([
            'krs_id' => 'krs_izin',
            'krs_student_id' => $student->student_id,
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => 3,
            'krs_max_sks' => 20,
            'krs_has_above_semester_item' => true,
            'krs_status' => $status,
        ]);

        DB::table('krs_items')->insert([
            'krs_item_id' => 'kri_izin',
            'krs_item_krs_id' => 'krs_izin',
            'krs_item_class_id' => 'cls_izin',
            'krs_item_sks' => 3,
        ]);

        return ['krs' => 'krs_izin'];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function decide(string $token, string $krsId, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/krs/{$krsId}/advisor-approval", $body);
    }

    public function test_the_approval_records_who_approved_and_when(): void
    {
        $plan = $this->plan();

        $this->decide($this->tokenForIdentifier(self::ADVISOR), $plan['krs'], [
            'decision' => 'APPROVED',
            'note' => 'Sudah diperiksa wali.',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'KRS advisor approval recorded successfully')
            ->assertJsonPath('data.krsId', $plan['krs'])
            ->assertJsonPath('data.status', 'DRAFT');

        $row = DB::table('krs')->where('krs_id', $plan['krs'])->first();

        $this->assertSame('lec_0415088501', $row->krs_advisor_approved_by);
        $this->assertNotNull($row->krs_advisor_approved_at);
        $this->assertSame('Sudah diperiksa wali.', $row->krs_note);

        $log = DB::table('audit_logs')->where('audit_log_action', 'krs.advisor_approved')->get();

        $this->assertCount(1, $log);
        $this->assertSame($plan['krs'], $log[0]->audit_log_entity_id);
        $this->assertSame('usr_'.self::ADVISOR, $log[0]->audit_log_user_id);
    }

    public function test_rejecting_takes_the_approval_away_and_keeps_the_note(): void
    {
        $plan = $this->plan();
        $advisor = $this->tokenForIdentifier(self::ADVISOR);

        $this->decide($advisor, $plan['krs'], ['decision' => 'APPROVED'])->assertOk();

        $this->decide($advisor, $plan['krs'], [
            'decision' => 'REJECTED',
            'note' => 'Ambil kelas semester ini dulu.',
        ])->assertOk();

        $row = DB::table('krs')->where('krs_id', $plan['krs'])->first();

        $this->assertNull($row->krs_advisor_approved_by);
        $this->assertNull($row->krs_advisor_approved_at);
        $this->assertSame('Ambil kelas semester ini dulu.', $row->krs_note);

        $this->assertSame(
            1,
            DB::table('audit_logs')->where('audit_log_action', 'krs.advisor_rejected')->count(),
        );
    }

    public function test_a_validated_plan_cannot_be_decided(): void
    {
        $plan = $this->plan(status: 'VALIDATED');

        $this->decide($this->tokenForIdentifier(self::ADVISOR), $plan['krs'], ['decision' => 'APPROVED'])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'krsId');

        $this->assertNull(
            DB::table('krs')->where('krs_id', $plan['krs'])->value('krs_advisor_approved_at'),
        );
    }

    public function test_an_unknown_decision_is_refused_without_touching_the_plan_or_the_log(): void
    {
        $plan = $this->plan();

        $this->decide($this->tokenForIdentifier(self::ADVISOR), $plan['krs'], ['decision' => 'MUNGKIN'])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'decision');

        $this->assertNull(
            DB::table('krs')->where('krs_id', $plan['krs'])->value('krs_advisor_approved_at'),
        );
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_a_student_cannot_decide_their_own_plan(): void
    {
        $plan = $this->plan();

        $this->decide($this->tokenForIdentifier('1153000001'), $plan['krs'], ['decision' => 'APPROVED'])
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_an_administrator_cannot_decide_even_though_they_validate(): void
    {
        $plan = $this->plan();
        $admin = User::factory()->create();
        $admin->roles()->attach('role_admin_prodi');

        $this->decide($admin->createToken('api')->plainTextToken, $plan['krs'], ['decision' => 'APPROVED'])
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_advisor_account_without_a_lecturer_record_answers_not_found(): void
    {
        $plan = $this->plan();
        $advisor = User::factory()->create();
        $advisor->roles()->attach('role_academic_advisor');

        $this->decide($advisor->createToken('api')->plainTextToken, $plan['krs'], ['decision' => 'APPROVED'])
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_missing_plan_answers_not_found(): void
    {
        $this->decide($this->tokenForIdentifier(self::ADVISOR), 'krs_tidak_ada', ['decision' => 'APPROVED'])
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }
}
