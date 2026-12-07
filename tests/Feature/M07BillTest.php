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
 * Bills (FR-T1-028, FR-T1-059; ERD T22).
 *
 * A student reads their own bills; `ADMIN_PRODI` reads the bills of the programme it is
 * assigned to and `BAAK` every one (CR-2026-10). The Uang SKS bill is issued from a stored
 * KRS at the credits taken times the rate per credit, and a second bill for the same plan
 * and period is refused rather than doubling the amount owed.
 */
class M07BillTest extends TestCase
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
        (new DemoIdentitySeeder('demo-password'))->run();
    }

    private function tokenForIdentifier(string $identifier): string
    {
        return User::where('user_identifier', $identifier)->firstOrFail()
            ->createToken('api')->plainTextToken;
    }

    /**
     * A bill row written directly, so the read tests do not depend on the write endpoint.
     */
    private function bill(string $studentId, string $billId, string $amount = '4500000'): void
    {
        DB::table('bills')->insert([
            'bill_id' => $billId,
            'bill_student_id' => $studentId,
            'bill_academic_period_id' => 'prd_20261',
            'bill_group_code' => 'SKS',
            'bill_group_name' => 'Uang SKS',
            'bill_amount' => $amount,
            'bill_remaining' => $amount,
            'bill_status' => 'UNPAID',
            'bill_scheme' => 'SKS',
            'bill_source_krs_id' => null,
            'bill_third_party_name' => null,
            'bill_due_date' => '2026-12-31',
            'bill_installment_allowed' => false,
        ]);
    }

    /**
     * A stored plan for one student, with the credits the bill amount is computed from.
     */
    private function storedKrs(string $studentId, string $status = 'VALIDATED', int $sks = 20): string
    {
        $krsId = 'krs_'.substr(md5(uniqid('', true)), 0, 20);

        DB::table('krs')->insert([
            'krs_id' => $krsId,
            'krs_student_id' => $studentId,
            'krs_academic_period_id' => 'prd_20261',
            'krs_total_sks' => $sks,
            'krs_max_sks' => 24,
            'krs_has_above_semester_item' => false,
            'krs_status' => $status,
        ]);

        return $krsId;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function issue(string $token, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/bills/from-krs', $body);
    }

    public function test_a_student_reads_only_their_own_bills(): void
    {
        $this->bill('std_'.self::FIRST_STUDENT, 'bil_20261_001');
        $this->bill('std_'.self::SECOND_STUDENT, 'bil_20261_002');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::FIRST_STUDENT))
            ->getJson('/api/v1/bills');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('std_'.self::FIRST_STUDENT, $response->json('data.0.studentId'));
        $this->assertSame(1, $response->json('meta.totalItems'));
    }

    /**
     * The demo administrator is assigned to Teknik Informatika (CR-2026-10), so it reads
     * that programme's bills — the first student's, not the Sistem Informasi one's.
     */
    public function test_the_administrator_reads_the_bills_of_their_programme(): void
    {
        $this->bill('std_'.self::FIRST_STUDENT, 'bil_20261_001');
        $this->bill('std_'.self::SECOND_STUDENT, 'bil_20261_002');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::ADMIN))
            ->getJson('/api/v1/bills');

        $response->assertOk();
        $this->assertSame(1, $response->json('meta.totalItems'));
        $this->assertSame('std_'.self::FIRST_STUDENT, $response->json('data.0.studentId'));
    }

    public function test_a_role_outside_the_contract_is_refused(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::LECTURER))
            ->getJson('/api/v1/bills')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson('/api/v1/bills')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_the_sks_bill_is_issued_from_a_stored_krs(): void
    {
        $krsId = $this->storedKrs('std_'.self::FIRST_STUDENT, sks: 20);

        $response = $this->issue($this->tokenForIdentifier(self::ADMIN), [
            'krsId' => $krsId,
            'ratePerCredit' => 225000,
            'dueDate' => '2026-12-31',
        ]);

        $response->assertCreated();
        $this->assertSame('bil_20261_001', $response->json('data.billId'));
        $this->assertSame('SKS', $response->json('data.groupCode'));
        $this->assertSame('Uang SKS', $response->json('data.groupName'));
        $this->assertSame('UNPAID', $response->json('data.status'));
        $this->assertSame('2026-12-31', $response->json('data.dueDate'));
        $this->assertSame(4500000.0, (float) $response->json('data.amount'));
        $this->assertSame(4500000.0, (float) $response->json('data.remaining'));

        $this->assertSame(1, DB::table('bills')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'bill.created')->count());
    }

    public function test_the_same_bill_twice_is_refused_by_name(): void
    {
        $krsId = $this->storedKrs('std_'.self::FIRST_STUDENT, sks: 20);
        $token = $this->tokenForIdentifier(self::ADMIN);

        $body = ['krsId' => $krsId, 'ratePerCredit' => 225000, 'dueDate' => '2026-12-31'];

        $this->issue($token, $body)->assertCreated();

        $response = $this->issue($token, $body);

        $response->assertStatus(422)->assertJsonPath('error.type', 'VALIDATION_ERROR');
        $this->assertSame('krsId', $response->json('error.details.0.field'));
        $this->assertSame(1, DB::table('bills')->count());
    }

    public function test_a_draft_krs_is_refused_by_name(): void
    {
        $krsId = $this->storedKrs('std_'.self::FIRST_STUDENT, status: 'DRAFT', sks: 20);

        $response = $this->issue($this->tokenForIdentifier(self::ADMIN), [
            'krsId' => $krsId,
            'ratePerCredit' => 225000,
            'dueDate' => '2026-12-31',
        ]);

        $response->assertStatus(422)->assertJsonPath('error.type', 'VALIDATION_ERROR');
        $this->assertSame('krsId', $response->json('error.details.0.field'));
        $this->assertSame(0, DB::table('bills')->count());
    }

    public function test_a_student_cannot_issue_a_bill(): void
    {
        $krsId = $this->storedKrs('std_'.self::FIRST_STUDENT, sks: 20);

        $this->issue($this->tokenForIdentifier(self::FIRST_STUDENT), [
            'krsId' => $krsId,
            'ratePerCredit' => 225000,
            'dueDate' => '2026-12-31',
        ])->assertStatus(403)->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->assertSame(0, DB::table('bills')->count());
    }

    public function test_reading_bills_leaves_one_audit_row(): void
    {
        $this->bill('std_'.self::FIRST_STUDENT, 'bil_20261_001');

        $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::FIRST_STUDENT))
            ->getJson('/api/v1/bills')
            ->assertOk();

        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'bill.viewed')->count());
    }
}
