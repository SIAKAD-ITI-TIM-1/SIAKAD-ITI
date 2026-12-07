<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Letters (FR-T1-031, FR-T1-032; ERD T24/T25).
 *
 * A student files a request that opens at status P and reads it back; BAAK reads every row.
 * Validation runs in two levels — lecturer first, dean second — and the dean level is refused
 * until the lecturer level is approved. A refusal ends the request with R and the admin note.
 */
class M08LetterTest extends TestCase
{
    use RefreshDatabase;

    private const FIRST_STUDENT = '1153000001';

    private const SECOND_STUDENT = '1153000002';

    private const ADVISOR = '0415088501';

    private const BAAK = '9000000002';

    private const TYPE = 'ltt_2279';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        (new DemoIdentitySeeder('demo-password'))->run();
    }

    private function tokenForIdentifier(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()
            ->createToken('api')->plainTextToken;
    }

    private function letter(string $studentId, string $status = 'P', ?string $lecturerAt = null): string
    {
        $letterId = 'ltr_'.substr(md5(uniqid('', true)), 0, 20);

        DB::table('letters')->insert([
            'letter_id' => $letterId,
            'letter_student_id' => $studentId,
            'letter_letter_type_id' => self::TYPE,
            'letter_unit_id' => '55201',
            'letter_academic_period_id' => 'prd_20261',
            'letter_submitted_at' => now(),
            'letter_number' => null,
            'letter_status' => $status,
            'letter_admin_note' => null,
            'letter_note' => 'Keterangan uji',
            'letter_file_path' => 'letters/uji.pdf',
            'letter_valid_lecturer_at' => $lecturerAt,
        ]);

        return $letterId;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function file(string $token, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/letters', $body);
    }

    private function decide(string $token, string $letterId, string $level, string $decision, ?string $note = null): TestResponse
    {
        $body = ['level' => $level, 'decision' => $decision];

        if ($note !== null) {
            $body['note'] = $note;
        }

        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/letters/{$letterId}/validate", $body);
    }

    /**
     * @return array<string, mixed>
     */
    private function request(): array
    {
        return [
            'letterTypeId' => self::TYPE,
            'academicPeriodId' => 'prd_20261',
            'note' => 'Mohon surat keterangan aktif untuk beasiswa.',
            'filePath' => 'letters/sk-aktif.pdf',
        ];
    }

    public function test_a_student_files_a_letter_and_reads_it_back(): void
    {
        $response = $this->file($this->tokenForIdentifier(self::FIRST_STUDENT), $this->request());

        $response->assertCreated();
        $this->assertSame('std_'.self::FIRST_STUDENT, $response->json('data.studentId'));
        $this->assertSame(self::TYPE, $response->json('data.letterTypeId'));
        $this->assertSame('Surat Keterangan Aktif', $response->json('data.letterTypeName'));
        $this->assertSame('55201', $response->json('data.unitId'));
        $this->assertSame('P', $response->json('data.status'));
        $this->assertNull($response->json('data.number'));
        $this->assertSame('letters/sk-aktif.pdf', $response->json('data.filePath'));

        $this->assertSame(1, DB::table('letters')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'letter.requested')->count());
    }

    public function test_a_non_pdf_file_is_refused_by_name(): void
    {
        $response = $this->file($this->tokenForIdentifier(self::FIRST_STUDENT), [
            'filePath' => 'letters/sk-aktif.docx',
        ] + $this->request());

        $response->assertStatus(422)->assertJsonPath('error.type', 'VALIDATION_ERROR');
        $this->assertSame('filePath', $response->json('error.details.0.field'));
        $this->assertSame(0, DB::table('letters')->count());
    }

    public function test_an_unknown_letter_type_is_refused_by_name(): void
    {
        $response = $this->file($this->tokenForIdentifier(self::FIRST_STUDENT), [
            'letterTypeId' => 'ltt_unknown',
        ] + $this->request());

        $response->assertStatus(422);
        $this->assertSame('letterTypeId', $response->json('error.details.0.field'));
    }

    public function test_baak_without_a_student_record_cannot_file(): void
    {
        $this->file($this->tokenForIdentifier(self::BAAK), $this->request())
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'studentId');
    }

    public function test_a_student_reads_only_their_own_letters(): void
    {
        $this->letter('std_'.self::FIRST_STUDENT);
        $this->letter('std_'.self::SECOND_STUDENT);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::FIRST_STUDENT))
            ->getJson('/api/v1/letters');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('std_'.self::FIRST_STUDENT, $response->json('data.0.studentId'));
    }

    public function test_baak_reads_every_letter(): void
    {
        $this->letter('std_'.self::FIRST_STUDENT);
        $this->letter('std_'.self::SECOND_STUDENT);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::BAAK))
            ->getJson('/api/v1/letters');

        $response->assertOk();
        $this->assertSame(2, $response->json('meta.totalItems'));
    }

    public function test_the_list_is_filtered_by_status(): void
    {
        $this->letter('std_'.self::FIRST_STUDENT, 'P');
        $this->letter('std_'.self::FIRST_STUDENT, 'D');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::FIRST_STUDENT))
            ->getJson('/api/v1/letters?status=D');

        $response->assertOk();
        $this->assertSame(1, $response->json('meta.totalItems'));
        $this->assertSame('D', $response->json('data.0.status'));
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson('/api/v1/letters')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_the_advisor_approves_the_lecturer_level_without_finishing_the_letter(): void
    {
        $letterId = $this->letter('std_'.self::FIRST_STUDENT);

        $response = $this->decide($this->tokenForIdentifier(self::ADVISOR), $letterId, 'LECTURER', 'APPROVED');

        $response->assertOk();
        $this->assertSame('P', $response->json('data.status'));
        $this->assertNotNull($response->json('data.validLecturerAt'));
        $this->assertNull($response->json('data.validDeanAt'));
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'letter.validated')->count());
    }

    public function test_the_dean_level_cannot_open_before_the_lecturer_level(): void
    {
        $letterId = $this->letter('std_'.self::FIRST_STUDENT);

        $this->decide($this->tokenForIdentifier(self::BAAK), $letterId, 'DEAN', 'APPROVED')
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT');

        $this->assertNull(DB::table('letters')->where('letter_id', $letterId)->value('letter_valid_dean_at'));
    }

    public function test_baak_cannot_sign_the_lecturer_level(): void
    {
        $letterId = $this->letter('std_'.self::FIRST_STUDENT);

        $this->decide($this->tokenForIdentifier(self::BAAK), $letterId, 'LECTURER', 'APPROVED')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    /**
     * One account holds both levels so a single token walks the whole chain: the Sanctum
     * guard remembers the first identity it resolved, and the combined role is the honest
     * way to prove the two levels build on each other.
     */
    public function test_both_levels_finish_the_letter(): void
    {
        $user = User::where('user_identifier', self::ADVISOR)->firstOrFail();
        DB::table('role_user')->insert([
            'role_user_id' => 'ru_test_baak_'.$user->user_id,
            'role_user_user_id' => $user->user_id,
            'role_user_role_id' => 'role_baak',
            'role_user_unit_id' => null,
            'role_user_created_at' => now(),
        ]);

        $token = $user->createToken('api')->plainTextToken;
        $letterId = $this->letter('std_'.self::FIRST_STUDENT);

        $this->decide($token, $letterId, 'LECTURER', 'APPROVED')->assertOk();
        $second = $this->decide($token, $letterId, 'DEAN', 'APPROVED');

        $second->assertOk();
        $this->assertSame('D', $second->json('data.status'));
        $this->assertNotNull($second->json('data.validDeanAt'));
        $this->assertSame(2, DB::table('audit_logs')->where('audit_log_action', 'letter.validated')->count());
    }

    public function test_a_rejection_needs_a_note(): void
    {
        $letterId = $this->letter('std_'.self::FIRST_STUDENT);

        $response = $this->decide($this->tokenForIdentifier(self::ADVISOR), $letterId, 'LECTURER', 'REJECTED');

        $response->assertStatus(422);
        $this->assertSame('note', $response->json('error.details.0.field'));
    }

    public function test_a_rejection_sets_the_status_and_the_admin_note(): void
    {
        $letterId = $this->letter('std_'.self::FIRST_STUDENT);

        $response = $this->decide(
            $this->tokenForIdentifier(self::ADVISOR),
            $letterId,
            'LECTURER',
            'REJECTED',
            'Berkas pendukung tidak terbaca.',
        );

        $response->assertOk();
        $this->assertSame('R', $response->json('data.status'));
        $this->assertSame('Berkas pendukung tidak terbaca.', $response->json('data.adminNote'));
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'letter.rejected')->count());
    }

    public function test_a_finished_letter_accepts_no_more_decisions(): void
    {
        $letterId = $this->letter('std_'.self::FIRST_STUDENT, 'D', now()->toDateTimeString());

        $this->decide($this->tokenForIdentifier(self::ADVISOR), $letterId, 'LECTURER', 'APPROVED')
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'STATE_CONFLICT');
    }

    public function test_an_unknown_letter_is_not_found(): void
    {
        $this->decide($this->tokenForIdentifier(self::ADVISOR), 'ltr_does_not_exist', 'LECTURER', 'APPROVED')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }
}
