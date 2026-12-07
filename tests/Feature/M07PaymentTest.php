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
 * Payments (FR-T1-029, FR-T1-030; ERD T23).
 *
 * The four official channels are readable by every contract role. A student pays one of
 * their own bills and receives an invoice; the history is read by the student's own rows or
 * by the programme the administrator is assigned to (CR-2026-10). A payment is created in
 * the waiting state, so the history dates a row by the moment it was paid.
 */
class M07PaymentTest extends TestCase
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

    private function bill(string $studentId, string $billId, string $remaining = '4500000'): void
    {
        DB::table('bills')->insert([
            'bill_id' => $billId,
            'bill_student_id' => $studentId,
            'bill_academic_period_id' => 'prd_20261',
            'bill_group_code' => 'SKS',
            'bill_group_name' => 'Uang SKS',
            'bill_amount' => $remaining,
            'bill_remaining' => $remaining,
            'bill_status' => 'UNPAID',
            'bill_scheme' => 'SKS',
            'bill_source_krs_id' => null,
            'bill_third_party_name' => null,
            'bill_due_date' => '2026-12-31',
            'bill_installment_allowed' => false,
        ]);
    }

    private function payment(string $paymentId, string $billId, string $channel, ?string $paidAt): void
    {
        DB::table('payments')->insert([
            'payment_id' => $paymentId,
            'payment_bill_id' => $billId,
            'payment_invoice_number' => 'PAY/20261/'.str_pad(substr($paymentId, -4), 7, '0', STR_PAD_LEFT),
            'payment_channel' => $channel,
            'payment_total' => '4500000',
            'payment_status' => $paidAt === null ? 'MENUNGGU' : 'BERHASIL',
            'payment_paid_at' => $paidAt,
            'payment_voucher_code' => null,
            'payment_deposit_used' => 0,
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function pay(string $token, array $body): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/payments', $body);
    }

    public function test_the_channel_catalogue_lists_the_four_official_channels(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::LECTURER))
            ->getJson('/api/v1/payment-channels');

        $response->assertOk();
        $this->assertCount(4, $response->json('data'));
        $this->assertSame(
            ['BNI', 'TOKOPEDIA_OVO', 'SHOPEE', 'INSTALLMENT'],
            array_column($response->json('data'), 'channelCode'),
        );
        $this->assertTrue($response->json('data.3.installment'));
    }

    public function test_a_student_reads_only_their_own_payments(): void
    {
        $this->bill('std_'.self::FIRST_STUDENT, 'bil_20261_001');
        $this->bill('std_'.self::SECOND_STUDENT, 'bil_20261_002');
        $this->payment('pay_20261_0000001', 'bil_20261_001', 'BNI', '2026-11-01 09:00:00');
        $this->payment('pay_20261_0000002', 'bil_20261_002', 'SHOPEE', '2026-11-02 09:00:00');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::FIRST_STUDENT))
            ->getJson('/api/v1/payments');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('bil_20261_001', $response->json('data.0.billId'));
        $this->assertSame(1, $response->json('meta.totalItems'));
    }

    public function test_the_administrator_reads_the_payments_of_their_programme(): void
    {
        $this->bill('std_'.self::FIRST_STUDENT, 'bil_20261_001');
        $this->bill('std_'.self::SECOND_STUDENT, 'bil_20261_002');
        $this->payment('pay_20261_0000001', 'bil_20261_001', 'BNI', '2026-11-01 09:00:00');
        $this->payment('pay_20261_0000002', 'bil_20261_002', 'SHOPEE', '2026-11-02 09:00:00');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenForIdentifier(self::ADMIN))
            ->getJson('/api/v1/payments');

        $response->assertOk();
        $this->assertSame(1, $response->json('meta.totalItems'));
        $this->assertSame('bil_20261_001', $response->json('data.0.billId'));
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->getJson('/api/v1/payments')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_a_student_pays_a_bill_and_receives_an_invoice(): void
    {
        $this->bill('std_'.self::FIRST_STUDENT, 'bil_20261_001');

        $response = $this->pay($this->tokenForIdentifier(self::FIRST_STUDENT), [
            'billId' => 'bil_20261_001',
            'channelCode' => 'BNI',
            'useDeposit' => false,
        ]);

        $response->assertCreated();
        $this->assertMatchesRegularExpression(
            '#^PAY/[0-9]{5}/[0-9]{7}$#',
            $response->json('data.invoiceNumber'),
        );
        $this->assertSame('MENUNGGU', $response->json('data.status'));
        $this->assertNull($response->json('data.paidAt'));
        $this->assertSame(0.0, (float) $response->json('data.depositUsed'));
        $this->assertSame(4500000.0, (float) $response->json('data.total'));

        $this->assertSame(1, DB::table('payments')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'payment.recorded')->count());
    }

    public function test_an_unknown_channel_is_refused_by_name(): void
    {
        $this->bill('std_'.self::FIRST_STUDENT, 'bil_20261_001');

        $response = $this->pay($this->tokenForIdentifier(self::FIRST_STUDENT), [
            'billId' => 'bil_20261_001',
            'channelCode' => 'MANDIRI',
            'useDeposit' => false,
        ]);

        $response->assertStatus(422)->assertJsonPath('error.type', 'VALIDATION_ERROR');
        $this->assertSame('channelCode', $response->json('error.details.0.field'));
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_a_bill_of_another_student_is_refused(): void
    {
        $this->bill('std_'.self::SECOND_STUDENT, 'bil_20261_002');

        $this->pay($this->tokenForIdentifier(self::FIRST_STUDENT), [
            'billId' => 'bil_20261_002',
            'channelCode' => 'BNI',
            'useDeposit' => false,
        ])->assertStatus(403)->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_an_unknown_bill_is_refused_by_name(): void
    {
        $response = $this->pay($this->tokenForIdentifier(self::FIRST_STUDENT), [
            'billId' => 'bil_does_not_exist',
            'channelCode' => 'BNI',
            'useDeposit' => false,
        ]);

        $response->assertStatus(422)->assertJsonPath('error.type', 'VALIDATION_ERROR');
        $this->assertSame('billId', $response->json('error.details.0.field'));
    }

    public function test_a_settled_bill_is_refused(): void
    {
        $this->bill('std_'.self::FIRST_STUDENT, 'bil_20261_001', remaining: '0');

        $this->pay($this->tokenForIdentifier(self::FIRST_STUDENT), [
            'billId' => 'bil_20261_001',
            'channelCode' => 'BNI',
            'useDeposit' => false,
        ])->assertStatus(409)->assertJsonPath('error.type', 'STATE_CONFLICT');

        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_the_history_is_filtered_by_date_and_channel(): void
    {
        $this->bill('std_'.self::FIRST_STUDENT, 'bil_20261_001');
        $this->payment('pay_20261_0000001', 'bil_20261_001', 'BNI', '2026-11-05 09:00:00');
        $this->payment('pay_20261_0000002', 'bil_20261_001', 'BNI', '2026-12-05 09:00:00');
        $this->payment('pay_20261_0000003', 'bil_20261_001', 'SHOPEE', '2026-12-10 09:00:00');

        $token = $this->tokenForIdentifier(self::FIRST_STUDENT);

        $byDate = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/payments?dateFrom=2026-12-01&dateTo=2026-12-31');
        $byDate->assertOk();
        $this->assertSame(2, $byDate->json('meta.totalItems'));

        $byChannel = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/payments?channelCode=SHOPEE');
        $byChannel->assertOk();
        $this->assertSame(1, $byChannel->json('meta.totalItems'));
        $this->assertSame('SHOPEE', $byChannel->json('data.0.channelCode'));

        $badChannel = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/payments?channelCode=MANDIRI');
        $badChannel->assertStatus(422)->assertJsonPath('error.type', 'VALIDATION_ERROR');
    }

    public function test_reading_payments_and_channels_leaves_one_audit_row_each(): void
    {
        $this->bill('std_'.self::FIRST_STUDENT, 'bil_20261_001');
        $token = $this->tokenForIdentifier(self::FIRST_STUDENT);

        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/payments')->assertOk();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/payment-channels')->assertOk();

        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'payment.viewed')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'payment_channel.viewed')->count());
    }
}
