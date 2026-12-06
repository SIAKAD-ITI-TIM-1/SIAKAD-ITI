<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CR-2026-10 Paket D, issue #171 — a consultation runs both ways (ERD T09, T55).
 *
 * Before these tables the session carried the student's one message and nothing else, so the
 * advice it asked for had nowhere to land. These tests hold the boundaries the issue names:
 * both sides write, the session's last-post time follows the newest message, and nobody else
 * reads the conversation.
 */
class M11ConsultationMessagesTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    /** Budi Santoso, Teknik Informatika. */
    private const STUDENT = 'std_1153000001';

    private const STUDENT_IDENTIFIER = '1153000001';

    /** Siti Nurhaliza, Sistem Informasi — another programme, another advisor. */
    private const OTHER_STUDENT = 'std_1153000002';

    private const OTHER_STUDENT_IDENTIFIER = '1153000002';

    /** Ahmad Fauzi, academic advisor of 55201 — the advisor the session names. */
    private const ADVISOR = 'lec_0415088501';

    private const ADVISOR_IDENTIFIER = '0415088501';

    /** Rina Kartika, ADMIN_PRODI — holds no `consultations.messages.*` code at all. */
    private const ADMIN = '9000000001';

    private const PERIOD = 'prd_20261';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    public function test_the_student_writes_the_question_and_the_advisor_answers_it(): void
    {
        $consultationId = $this->consultationSession(self::STUDENT, self::ADVISOR);

        $this->send("/api/v1/consultations/{$consultationId}/messages", self::STUDENT_IDENTIFIER, [
            'body' => 'Pak, apakah saya boleh mengambil 24 SKS semester depan?',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.consultationId', $consultationId)
            ->assertJsonPath('data.senderName', 'Budi Santoso');

        $this->send("/api/v1/consultations/{$consultationId}/messages", self::ADVISOR_IDENTIFIER, [
            'body' => 'Boleh, kalau IPK semester ini di atas 3,00.',
        ])
            ->assertOk()
            ->assertJsonPath('data.senderName', 'Ahmad Fauzi');

        $this->fetch("/api/v1/consultations/{$consultationId}/messages", self::STUDENT_IDENTIFIER)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonPath('data.0.body', 'Pak, apakah saya boleh mengambil 24 SKS semester depan?')
            ->assertJsonPath('data.1.body', 'Boleh, kalau IPK semester ini di atas 3,00.');
    }

    public function test_a_new_message_moves_the_sessions_last_post_time(): void
    {
        $consultationId = $this->consultationSession(self::STUDENT, self::ADVISOR);

        $this->assertNull(
            DB::table('consultations')->where('consultation_id', $consultationId)->value('consultation_last_post_at'),
        );

        $this->send("/api/v1/consultations/{$consultationId}/messages", self::STUDENT_IDENTIFIER, [
            'body' => 'Pak, mohon arahan.',
        ])->assertOk();

        $this->assertNotNull(
            DB::table('consultations')->where('consultation_id', $consultationId)->value('consultation_last_post_at'),
        );
    }

    public function test_another_student_is_told_the_session_does_not_exist(): void
    {
        $consultationId = $this->consultationSession(self::STUDENT, self::ADVISOR);

        $this->fetch("/api/v1/consultations/{$consultationId}/messages", self::OTHER_STUDENT_IDENTIFIER)
            ->assertNotFound()
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_lecturer_who_is_not_the_named_advisor_is_refused(): void
    {
        // A second academic advisor of the same programme: the gate lets them in, the row
        // refuses them, because the session already names who it belongs to.
        $otherAdvisor = $this->otherAdvisor();

        $consultationId = $this->consultationSession(self::STUDENT, self::ADVISOR);

        $this->fetch("/api/v1/consultations/{$consultationId}/messages", $otherAdvisor)
            ->assertForbidden()
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_account_without_the_code_is_refused(): void
    {
        $consultationId = $this->consultationSession(self::STUDENT, self::ADVISOR);

        $this->fetch("/api/v1/consultations/{$consultationId}/messages", self::ADMIN)
            ->assertForbidden();
    }

    public function test_a_blank_message_is_refused_by_the_contract_and_not_by_the_table(): void
    {
        $consultationId = $this->consultationSession(self::STUDENT, self::ADVISOR);

        $this->send("/api/v1/consultations/{$consultationId}/messages", self::STUDENT_IDENTIFIER, [
            'body' => '   ',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'body');

        $this->assertSame(0, DB::table('consultation_messages')->count());
    }

    public function test_a_body_longer_than_the_column_is_refused(): void
    {
        $consultationId = $this->consultationSession(self::STUDENT, self::ADVISOR);

        $this->send("/api/v1/consultations/{$consultationId}/messages", self::STUDENT_IDENTIFIER, [
            'body' => str_repeat('a', 2001),
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'body');
    }

    public function test_an_unknown_session_is_not_found(): void
    {
        $this->fetch('/api/v1/consultations/csl_tidak_ada/messages', self::STUDENT_IDENTIFIER)
            ->assertNotFound();
    }

    public function test_every_write_leaves_one_row_in_the_audit_trail(): void
    {
        $consultationId = $this->consultationSession(self::STUDENT, self::ADVISOR);

        $this->send("/api/v1/consultations/{$consultationId}/messages", self::STUDENT_IDENTIFIER, ['body' => 'Satu'])
            ->assertOk();

        $this->send("/api/v1/consultations/{$consultationId}/messages", self::ADVISOR_IDENTIFIER, ['body' => 'Dua'])
            ->assertOk();

        $this->assertSame(
            2,
            DB::table('audit_logs')->where('audit_log_action', 'consultation.message_sent')->count(),
        );
    }

    private function tokenFor(string $identifier): string
    {
        $user = User::where('user_identifier', $identifier)->firstOrFail();

        return $user->createToken('api')->plainTextToken;
    }

    private function fetch(string $uri, string $identifier): TestResponse
    {
        return $this->as($identifier)->getJson($uri);
    }

    private function send(string $uri, string $identifier, array $body): TestResponse
    {
        return $this->as($identifier)->postJson($uri, $body);
    }

    /**
     * Point the next call at one account.
     *
     * Sanctum's guard is resolved once per application instance and keeps the user it found, so
     * a test that writes as the student and then answers as the advisor would answer as the
     * student again. The guards are dropped on purpose here; each request then authenticates
     * from its own token, as a real client does.
     */
    private function as(string $identifier): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($identifier));
    }

    /**
     * A second academic advisor of 55201, so "the programme" and "this session" can be told
     * apart: they hold the same code as Ahmad Fauzi and still may not read his conversation.
     */
    private function otherAdvisor(): string
    {
        $identifier = '0415088502';
        $userId = 'usr_'.$identifier;

        DB::table('users')->insert([
            'user_id' => $userId,
            'user_identifier' => $identifier,
            'user_password_hash' => bcrypt(self::DEMO_PASSWORD),
            'user_full_name' => 'Siti Aminah',
            'user_email' => $identifier.'@demo.siakad.test',
            'user_language' => 'ID',
            'user_status' => 'ACTIVE',
        ]);

        DB::table('lecturers')->insert([
            'lecturer_id' => 'lec_'.$identifier,
            'lecturer_user_id' => $userId,
            'lecturer_nidn' => $identifier,
            'lecturer_full_name' => 'Siti Aminah',
            'lecturer_unit_id' => '55201',
            'lecturer_status' => 'AKTIF',
        ]);

        foreach (['role_lecturer' => null, 'role_academic_advisor' => '55201'] as $roleId => $unitId) {
            DB::table('role_user')->insert([
                'role_user_id' => 'ru_'.$identifier.'_'.$roleId,
                'role_user_user_id' => $userId,
                'role_user_role_id' => $roleId,
                'role_user_unit_id' => $unitId,
            ]);
        }

        return $identifier;
    }

    /**
     * A session written straight into the table: `POST /consultations` is still owed by the
     * contract, and this file is about the conversation inside the session.
     */
    private function consultationSession(string $studentId, string $advisorId): string
    {
        $consultationId = 'csl_'.Str::ulid();

        DB::table('consultations')->insert([
            'consultation_id' => $consultationId,
            'consultation_student_id' => $studentId,
            'consultation_advisor_lecturer_id' => $advisorId,
            'consultation_academic_period_id' => self::PERIOD,
            'consultation_date' => '2026-12-06',
            'consultation_topic' => 'Rencana studi semester ganjil',
            'consultation_discussion' => 'Beban SKS dan mata kuliah semester atas',
            'consultation_status' => 'OPEN',
            'consultation_krs_approved' => false,
        ]);

        return $consultationId;
    }
}
