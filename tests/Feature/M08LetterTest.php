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
 * Letters (FR-T1-031; ERD T24/T25).
 *
 * A student files a request that opens at status P and reads it back; BAAK reads every row.
 * A supporting file that is not a PDF is refused, and the type has to come from the list.
 */
class M08LetterTest extends TestCase
{
    use RefreshDatabase;

    private const FIRST_STUDENT = '1153000001';

    private const SECOND_STUDENT = '1153000002';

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

    private function letter(string $studentId, string $status = 'P'): string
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
}
