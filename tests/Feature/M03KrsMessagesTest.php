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
 * CR-2026-10 §5, issue #170 — the KRS conversation runs both ways.
 *
 * Before this table the plan carried the student's question and nothing else, so the thread
 * ended where the answer was needed. These tests hold the boundaries the issue names: both
 * sides write, the thread keeps its order, nobody else reaches it, and every write leaves one
 * row in the audit trail.
 *
 * One signed-in account per test on purpose: a feature test in this suite keeps the guard it
 * resolved first, so a second identity inside the same test would be answered as the first.
 * Rows the other side would have written are inserted straight into the table instead.
 */
class M03KrsMessagesTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    /** Budi Santoso, Teknik Informatika. */
    private const STUDENT = 'std_1153000001';

    private const STUDENT_USER = 'usr_1153000001';

    private const STUDENT_IDENTIFIER = '1153000001';

    /** Siti Nurhaliza, Sistem Informasi — another programme, another plan. */
    private const OTHER_STUDENT = 'std_1153000002';

    private const OTHER_STUDENT_IDENTIFIER = '1153000002';

    private const PERIOD = 'prd_20261';

    /** Ahmad Fauzi, academic advisor of 55201 (Teknik Informatika). */
    private const ADVISOR_IDENTIFIER = '0415088501';

    private const ADVISOR_USER = 'usr_0415088501';

    /** Rina Kartika, ADMIN_PRODI — holds no `krs.messages.*` code at all. */
    private const ADMIN_IDENTIFIER = '9000000001';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    private function tokenFor(string $identifier): string
    {
        $user = User::where('user_identifier', $identifier)->firstOrFail();

        return $user->createToken('api')->plainTextToken;
    }

    private function fetch(string $uri, string $identifier): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($identifier))
            ->getJson($uri);
    }

    private function send(string $uri, string $identifier, array $body): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($identifier))
            ->postJson($uri, $body);
    }

    /**
     * A plan written straight into the table: these tests are about the thread, and the draft
     * that `GET /krs` opens is covered by the other file.
     */
    private function plan(string $studentId): string
    {
        $krsId = 'krs_'.strtoupper(substr(md5($studentId), 0, 20));

        DB::table('krs')->insert([
            'krs_id' => $krsId,
            'krs_student_id' => $studentId,
            'krs_academic_period_id' => self::PERIOD,
            'krs_total_sks' => 0,
            'krs_max_sks' => 20,
            'krs_status' => 'DRAFT',
        ]);

        return $krsId;
    }

    /**
     * A message the other side would have written, inserted without a request.
     */
    private function message(string $krsId, string $senderUserId, string $body, string $id): void
    {
        DB::table('krs_messages')->insert([
            'krs_message_id' => $id,
            'krs_message_krs_id' => $krsId,
            'krs_message_sender_user_id' => $senderUserId,
            'krs_message_body' => $body,
            'krs_message_created_at' => now(),
        ]);
    }

    public function test_a_student_writes_a_message_into_their_own_plan(): void
    {
        $krsId = $this->plan(self::STUDENT);

        $this->send("/api/v1/krs/{$krsId}/messages", self::STUDENT_IDENTIFIER, [
            'body' => 'Pak, saya mau menambah satu mata kuliah semester atas.',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.krsId', $krsId)
            ->assertJsonPath('data.senderUserId', self::STUDENT_USER)
            ->assertJsonPath('data.senderName', 'Budi Santoso')
            ->assertJsonPath('data.body', 'Pak, saya mau menambah satu mata kuliah semester atas.');

        $this->assertDatabaseHas('krs_messages', [
            'krs_message_krs_id' => $krsId,
            'krs_message_body' => 'Pak, saya mau menambah satu mata kuliah semester atas.',
        ]);
    }

    public function test_the_advisor_reads_the_question_the_student_left(): void
    {
        $krsId = $this->plan(self::STUDENT);
        $this->message($krsId, self::STUDENT_USER, 'Pertanyaan mahasiswa', 'krm_01JA0000000000000000000001');

        $this->fetch("/api/v1/krs/{$krsId}/messages", self::ADVISOR_IDENTIFIER)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 1)
            ->assertJsonPath('data.0.body', 'Pertanyaan mahasiswa')
            ->assertJsonPath('data.0.senderName', 'Budi Santoso');
    }

    public function test_the_answer_is_written_by_the_advisor_and_lands_after_the_question(): void
    {
        $krsId = $this->plan(self::STUDENT);
        $this->message($krsId, self::STUDENT_USER, 'Pertanyaan mahasiswa', 'krm_01JA0000000000000000000001');

        $this->send("/api/v1/krs/{$krsId}/messages", self::ADVISOR_IDENTIFIER, ['body' => 'Jawaban pembimbing'])
            ->assertOk()
            ->assertJsonPath('data.senderUserId', self::ADVISOR_USER)
            ->assertJsonPath('data.senderName', 'Ahmad Fauzi')
            ->assertJsonPath('data.body', 'Jawaban pembimbing');

        $this->fetch("/api/v1/krs/{$krsId}/messages", self::ADVISOR_IDENTIFIER)
            ->assertOk()
            ->assertJsonPath('meta.totalItems', 2)
            ->assertJsonPath('data.0.body', 'Pertanyaan mahasiswa')
            ->assertJsonPath('data.1.body', 'Jawaban pembimbing');
    }

    public function test_two_messages_written_in_the_same_second_keep_the_order_they_were_written(): void
    {
        $krsId = $this->plan(self::STUDENT);

        // One timestamp on purpose: the sort falls back to the id, which is a ULID, so the
        // second message must not come back first.
        foreach (['pertama' => 'krm_01JA0000000000000000000001', 'kedua' => 'krm_01JA0000000000000000000002'] as $body => $id) {
            DB::table('krs_messages')->insert([
                'krs_message_id' => $id,
                'krs_message_krs_id' => $krsId,
                'krs_message_sender_user_id' => self::STUDENT_USER,
                'krs_message_body' => $body,
                'krs_message_created_at' => '2026-12-06 09:00:00',
            ]);
        }

        $this->fetch("/api/v1/krs/{$krsId}/messages", self::STUDENT_IDENTIFIER)
            ->assertOk()
            ->assertJsonPath('data.0.body', 'pertama')
            ->assertJsonPath('data.1.body', 'kedua');
    }

    public function test_another_student_cannot_read_the_thread(): void
    {
        $krsId = $this->plan(self::STUDENT);
        $this->message($krsId, self::STUDENT_USER, 'Rahasia', 'krm_01JA0000000000000000000001');

        $this->fetch("/api/v1/krs/{$krsId}/messages", self::OTHER_STUDENT_IDENTIFIER)->assertNotFound();
    }

    public function test_another_student_cannot_write_into_the_thread(): void
    {
        $krsId = $this->plan(self::STUDENT);

        $this->send("/api/v1/krs/{$krsId}/messages", self::OTHER_STUDENT_IDENTIFIER, ['body' => 'Menyusup'])
            ->assertNotFound();

        $this->assertSame(0, DB::table('krs_messages')->count());
    }

    public function test_an_advisor_of_another_programme_is_refused(): void
    {
        // The plan belongs to the Sistem Informasi student; this advisor holds 55201.
        $krsId = $this->plan(self::OTHER_STUDENT);

        $this->fetch("/api/v1/krs/{$krsId}/messages", self::ADVISOR_IDENTIFIER)->assertForbidden();

        $this->send("/api/v1/krs/{$krsId}/messages", self::ADVISOR_IDENTIFIER, ['body' => 'Halo'])
            ->assertForbidden();

        $this->assertSame(0, DB::table('krs_messages')->count());
    }

    public function test_a_role_without_the_code_is_refused_at_the_gate(): void
    {
        $krsId = $this->plan(self::STUDENT);

        // ADMIN_PRODI reads and validates plans, but the contract gives this conversation to
        // the student and their advisor alone.
        $this->fetch("/api/v1/krs/{$krsId}/messages", self::ADMIN_IDENTIFIER)->assertForbidden();
    }

    public function test_an_empty_message_is_refused_and_writes_nothing(): void
    {
        $krsId = $this->plan(self::STUDENT);

        $this->send("/api/v1/krs/{$krsId}/messages", self::STUDENT_IDENTIFIER, ['body' => "   \n  "])
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'body');

        $this->send("/api/v1/krs/{$krsId}/messages", self::STUDENT_IDENTIFIER, [])
            ->assertStatus(422);

        $this->assertSame(0, DB::table('krs_messages')->count());
    }

    public function test_a_plan_that_does_not_exist_answers_404(): void
    {
        $this->fetch('/api/v1/krs/krs_tidak_ada/messages', self::STUDENT_IDENTIFIER)->assertNotFound();
    }

    public function test_every_message_leaves_one_audit_row(): void
    {
        $krsId = $this->plan(self::STUDENT);
        $this->message($krsId, self::STUDENT_USER, 'Satu', 'krm_01JA0000000000000000000001');

        $this->send("/api/v1/krs/{$krsId}/messages", self::ADVISOR_IDENTIFIER, ['body' => 'Dua'])->assertOk();

        $rows = DB::table('audit_logs')->where('audit_log_action', 'krs.message_sent')->get();

        $this->assertCount(1, $rows);
        $this->assertSame(self::ADVISOR_USER, $rows->first()->audit_log_user_id);

        // The read leaves its own record, never another write.
        $this->fetch("/api/v1/krs/{$krsId}/messages", self::ADVISOR_IDENTIFIER)->assertOk();

        $this->assertSame(
            1,
            DB::table('audit_logs')->where('audit_log_action', 'krs.message_sent')->count(),
        );
    }
}
