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
 * The three-level leave chain (FR-T1-060, SRS FR-053).
 *
 * A request starts at DIAJUKAN, moves through the advisor and the head of programme,
 * and only the third approval puts the student on leave. A stage that arrives early, a
 * request that is already finished, and a rejection are covered here; each test holds
 * one signed-in account, because the token guard remembers the first one it resolved.
 */
class M03LeaveTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private const REASON = 'Cuti satu semester karena urusan keluarga yang tidak dapat ditunda.';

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
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function body(array $override = []): array
    {
        return $override + [
            'academicPeriodId' => 'prd_20261',
            'startSemester' => 3,
            'reason' => self::REASON,
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function submit(string $token, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/leaves', $body);
    }

    private function decide(string $token, string $leaveId, string $stage, string $decision, ?string $note = null): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/leaves/{$leaveId}/approvals", array_filter([
                'stage' => $stage,
                'decision' => $decision,
                'note' => $note,
            ], fn ($value) => $value !== null));
    }

    /**
     * A request already sitting in the given state, written straight to the table.
     *
     * @param  array<string, mixed>  $extra
     */
    private function leaveRow(string $status = 'DIAJUKAN', array $extra = []): string
    {
        $leaveId = 'lve_'.substr(md5(uniqid('', true)), 0, 20);

        DB::table('leave_requests')->insert($extra + [
            'leave_request_id' => $leaveId,
            'leave_request_student_id' => 'std_1153000001',
            'leave_request_academic_period_id' => 'prd_20261',
            'leave_request_kind' => 'CUTI',
            'leave_request_start_semester' => 3,
            'leave_request_reason' => self::REASON,
            'leave_request_status' => $status,
        ]);

        return $leaveId;
    }

    public function test_a_student_files_a_leave_request_for_a_period(): void
    {
        $this->submit($this->tokenForIdentifier('1153000001'), $this->body())
            ->assertStatus(201)
            ->assertJsonPath('data.kind', 'CUTI')
            ->assertJsonPath('data.status', 'DIAJUKAN')
            ->assertJsonPath('data.startSemester', 3)
            ->assertJsonPath('data.studentId', 'std_1153000001')
            ->assertJsonPath('data.academicPeriodId', 'prd_20261')
            ->assertJsonPath('data.advisorApprovedAt', null);

        $this->assertSame(1, DB::table('leave_requests')->count());
    }

    public function test_the_submission_is_written_to_the_audit_trail(): void
    {
        $this->submit($this->tokenForIdentifier('1153000001'), $this->body())->assertStatus(201);

        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'leave.requested')->count());
    }

    public function test_a_student_reads_only_their_own_requests(): void
    {
        $this->leaveRow();

        $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier('1153000002'))
            ->getJson('/api/v1/leaves')
            ->assertStatus(200)
            ->assertJsonPath('meta.totalItems', 0);
    }

    public function test_a_second_open_request_for_the_same_period_is_refused(): void
    {
        $token = $this->tokenForIdentifier('1153000001');

        $this->submit($token, $this->body())->assertStatus(201);

        $this->submit($token, $this->body())
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'academicPeriodId');

        $this->assertSame(1, DB::table('leave_requests')->count());
    }

    public function test_a_reason_too_short_to_explain_anything_is_refused(): void
    {
        $this->submit($this->tokenForIdentifier('1153000001'), $this->body(['reason' => 'sakit']))
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'reason');
    }

    public function test_a_staff_account_cannot_file_a_request(): void
    {
        $this->submit($this->tokenForIdentifier('9000000003'), $this->body())
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_the_advisor_approval_moves_the_request_to_the_head_of_programme(): void
    {
        $leaveId = $this->leaveRow();

        $this->decide($this->tokenForIdentifier('0415088501'), $leaveId, 'PA', 'APPROVED')
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'DISETUJUI_PA')
            ->assertJsonPath('data.kaprodiApprovedAt', null);

        $row = DB::table('leave_requests')->where('leave_request_id', $leaveId)->first();

        $this->assertNotNull($row->leave_request_advisor_approved_at);

        // The first stage approves the request, not the leave: the student still attends.
        $this->assertSame(
            'AKTIF',
            DB::table('students')->where('student_id', 'std_1153000001')->value('student_status'),
        );
    }

    public function test_the_head_of_programme_may_not_decide_before_the_advisor(): void
    {
        $leaveId = $this->leaveRow();

        $this->decide($this->tokenForIdentifier('9000000003'), $leaveId, 'KAPRODI', 'APPROVED')
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'stage');

        $this->assertSame(
            'DIAJUKAN',
            DB::table('leave_requests')->where('leave_request_id', $leaveId)->value('leave_request_status'),
        );
    }

    public function test_the_head_of_programme_moves_a_request_the_advisor_passed(): void
    {
        $leaveId = $this->leaveRow('DISETUJUI_PA', ['leave_request_advisor_approved_by' => 'usr_0415088501']);

        $this->decide($this->tokenForIdentifier('9000000003'), $leaveId, 'KAPRODI', 'APPROVED')
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'DISETUJUI_KAPRODI');

        $this->assertNotNull(
            DB::table('leave_requests')->where('leave_request_id', $leaveId)->value('leave_request_kaprodi_approved_at'),
        );
    }

    public function test_academic_affairs_signs_the_chain_off_and_puts_the_student_on_leave(): void
    {
        $leaveId = $this->leaveRow('DISETUJUI_KAPRODI');

        $this->decide($this->tokenForIdentifier('9000000002'), $leaveId, 'BAAK', 'APPROVED')
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'DISETUJUI_BAAK');

        $this->assertSame(
            'CUTI',
            DB::table('students')->where('student_id', 'std_1153000001')->value('student_status'),
        );
    }

    public function test_a_rejection_stops_the_chain_and_keeps_the_note(): void
    {
        $leaveId = $this->leaveRow('DISETUJUI_PA');

        $this->decide($this->tokenForIdentifier('9000000003'), $leaveId, 'KAPRODI', 'REJECTED', 'Sisa cuti sebelumnya belum selesai.')
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'DITOLAK')
            ->assertJsonPath('data.rejectionNote', 'Sisa cuti sebelumnya belum selesai.');

        $this->assertSame(
            'AKTIF',
            DB::table('students')->where('student_id', 'std_1153000001')->value('student_status'),
        );
    }

    public function test_a_rejection_without_a_note_is_refused(): void
    {
        $leaveId = $this->leaveRow('DISETUJUI_PA');

        $this->decide($this->tokenForIdentifier('9000000003'), $leaveId, 'KAPRODI', 'REJECTED')
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'note');
    }

    public function test_a_finished_request_cannot_be_decided_again(): void
    {
        $leaveId = $this->leaveRow('DISETUJUI_BAAK');

        $this->decide($this->tokenForIdentifier('9000000002'), $leaveId, 'BAAK', 'APPROVED')
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'stage');
    }

    public function test_a_role_that_does_not_own_the_stage_is_refused(): void
    {
        $leaveId = $this->leaveRow();

        $this->decide($this->tokenForIdentifier('9000000002'), $leaveId, 'PA', 'APPROVED')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_unknown_request_answers_not_found(): void
    {
        $this->decide($this->tokenForIdentifier('9000000003'), 'lve_doesnotexist', 'KAPRODI', 'APPROVED')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_staff_account_reads_every_request_and_can_filter_by_status(): void
    {
        $this->leaveRow('DIAJUKAN');
        $this->leaveRow('DITOLAK', ['leave_request_rejection_note' => 'Dokumen kurang.']);

        $token = $this->tokenForIdentifier('9000000003');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/leaves')
            ->assertStatus(200)
            ->assertJsonPath('meta.totalItems', 2);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/leaves?status=DITOLAK')
            ->assertStatus(200)
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.status', 'DITOLAK');
    }

    public function test_a_student_account_without_a_student_record_is_refused(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach('role_student');

        $this->submit($user->createToken('api')->plainTextToken, $this->body())
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'studentId');
    }

    public function test_a_guest_reads_no_leave(): void
    {
        $this->getJson('/api/v1/leaves')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }
}
