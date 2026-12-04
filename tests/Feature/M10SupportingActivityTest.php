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
 * Supporting activities (FR-T1-035, ERD T30-T31).
 *
 * A student records KKN, kerja praktek, PKM, competitions, and student activities against a
 * period and reads their own back; `ADMIN_PRODI` reads the rows of the programme it is assigned
 * to, and only a `UNIVERSITY` scope reads every row (CR-2026-10). The decree pair makes a
 * row official, so the same decree twice answers 422 instead of doubling the record.
 */
class M10SupportingActivityTest extends TestCase
{
    use RefreshDatabase;

    private const FIRST_STUDENT = '1153000001';

    private const SECOND_STUDENT = '1153000002';

    private const ADMIN = '9000000001';

    private const LECTURER = '0415088501';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder('demo-password'))->run();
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
            'unitId' => '55201',
            'academicPeriodId' => 'prd_20261',
            'typeId' => 'A01',
            'departmentId' => 'Teknik Informatika',
            'departmentEn' => 'Informatics Engineering',
            'group' => 'Kelompok 3',
            'companyName' => 'PT Contoh Nusantara',
            'companyAddress' => 'Jl. Raya Puspiptek, Tangerang Selatan',
            'startDate' => '2026-07-01',
            'endDate' => '2026-08-31',
            'decreeNumber' => 'SK/KKN/2026/001',
            'decreeDate' => '2026-06-20',
        ];
    }

    private function row(string $studentId, string $decreeNumber, string $typeId = 'A01'): string
    {
        $activityId = 'sup_'.substr(md5(uniqid('', true)), 0, 20);

        DB::table('supporting_activities')->insert([
            'supporting_activity_id' => $activityId,
            'supporting_activity_student_id' => $studentId,
            'supporting_activity_unit_id' => '55201',
            'supporting_activity_academic_period_id' => 'prd_20261',
            'supporting_activity_type_id' => $typeId,
            'supporting_activity_department_id' => 'Teknik Informatika',
            'supporting_activity_department_en' => 'Informatics Engineering',
            'supporting_activity_start_date' => '2026-07-01',
            'supporting_activity_end_date' => '2026-08-31',
            'supporting_activity_decree_number' => $decreeNumber,
            'supporting_activity_decree_date' => '2026-06-20',
        ]);

        return $activityId;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function record(string $token, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/supporting-activities', $body);
    }

    public function test_a_student_reads_only_their_own_rows(): void
    {
        $this->row('std_'.self::FIRST_STUDENT, 'SK/2026/001');
        $this->row('std_'.self::SECOND_STUDENT, 'SK/2026/002');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::FIRST_STUDENT))
            ->getJson('/api/v1/supporting-activities');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('std_'.self::FIRST_STUDENT, $response->json('data.0.studentId'));
        $this->assertSame(1, $response->json('meta.totalItems'));
    }

    /**
     * The demo administrator is assigned to Teknik Informatika (CR-2026-10), so the rows they
     * read are that programme's students' — one of the two here, not both, and the class
     * docblock's "reads every row" now belongs to a `UNIVERSITY` scope alone.
     */
    public function test_the_administrator_reads_the_rows_of_their_programme(): void
    {
        $this->row('std_'.self::FIRST_STUDENT, 'SK/2026/001');
        $this->row('std_'.self::SECOND_STUDENT, 'SK/2026/002');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::ADMIN))
            ->getJson('/api/v1/supporting-activities');

        $response->assertOk();
        $this->assertSame(1, $response->json('meta.totalItems'));
        $this->assertSame('std_'.self::FIRST_STUDENT, $response->json('data.0.studentId'));
    }

    public function test_a_role_outside_the_contract_is_refused(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::LECTURER))
            ->getJson('/api/v1/supporting-activities')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_a_student_records_an_activity_and_it_is_audited(): void
    {
        $response = $this->record($this->tokenForIdentifier(self::FIRST_STUDENT), $this->body());

        $response->assertCreated();
        $this->assertSame('SK/KKN/2026/001', $response->json('data.decreeNumber'));
        $this->assertSame('std_'.self::FIRST_STUDENT, $response->json('data.studentId'));
        $this->assertStringStartsWith('sup_', $response->json('data.supportingId'));

        $this->assertSame(1, DB::table('supporting_activities')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'supporting_activity.created')->count());
    }

    public function test_an_unknown_unit_is_refused_by_name(): void
    {
        $response = $this->record($this->tokenForIdentifier(self::FIRST_STUDENT), $this->body(['unitId' => '99999']));

        $response->assertStatus(422)->assertJsonPath('error.type', 'VALIDATION_ERROR');
        $this->assertSame('unitId', $response->json('error.details.0.field'));
    }

    public function test_an_end_before_the_start_is_refused_by_name(): void
    {
        $response = $this->record($this->tokenForIdentifier(self::FIRST_STUDENT), $this->body([
            'startDate' => '2026-08-31',
            'endDate' => '2026-07-01',
        ]));

        $response->assertStatus(422);
        $this->assertSame('endDate', $response->json('error.details.0.field'));
    }

    public function test_the_same_decree_twice_is_refused_by_name(): void
    {
        $token = $this->tokenForIdentifier(self::FIRST_STUDENT);

        $this->record($token, $this->body())->assertCreated();

        $response = $this->record($token, $this->body(['companyName' => 'PT Lain']));

        $response->assertStatus(422)->assertJsonPath('error.type', 'VALIDATION_ERROR');
        $this->assertSame('decreeNumber', $response->json('error.details.0.field'));
        $this->assertSame(1, DB::table('supporting_activities')->count());
    }
}
