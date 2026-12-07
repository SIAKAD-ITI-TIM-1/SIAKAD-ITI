<?php

namespace App\Services;

use App\Models\User;
use App\Support\Concerns\NarrowsByScope;
use App\Support\PaymentChannel;
use App\Support\RowReach;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Payments behind FR-T1-029 and FR-T1-030 (ERD T23).
 *
 * A payment settles one bill through one of the four official channels and receives the
 * invoice number the student keeps. The history is read by the student's own rows, or by a
 * scope that reaches a study programme (CR-2026-10 Paket A); the payment belongs to a
 * student through the bill it settles, so the bill's student is what places the row.
 *
 * A payment is created MENUNGGU, the state the contract example shows, and nothing in
 * contract M07 completes it — the bank callback that would set BERHASIL is outside the
 * scope (FR-T1-029 AC 3), so `payment_paid_at` stays empty until some other path fills it.
 * The date filter therefore matches a row by `payment_paid_at`, which is the only date the
 * ERD keeps on this table; a waiting row carries none and is outside a date-filtered
 * history.
 *
 * `payment_deposit_used` stays 0: no deposit ledger exists in the schema yet, so a request
 * that asks to use a deposit is answered honestly rather than inventing a balance.
 */
class PaymentService
{
    use NarrowsByScope;

    /**
     * The four official channels, in the contract's shape.
     *
     * @return list<array<string, mixed>>
     */
    public function channels(): array
    {
        return PaymentChannel::all();
    }

    /**
     * The rows the caller may read.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listFor(User $user, array $filters, int $page, int $limit): LengthAwarePaginator
    {
        $student = $this->student($user);

        $query = DB::table('payments')
            ->join('bills', 'bills.bill_id', '=', 'payments.payment_bill_id')
            ->select('payments.*')
            ->orderByDesc('payments.payment_paid_at')
            ->orderByDesc('payments.payment_id');

        // How far `payments.view` reaches (CR-2026-10 Paket A).
        $reach = $this->rowReach($user, 'payments.view');

        if ($reach->reachesAll()) {
            // Nothing to narrow.
        } elseif (! $reach->reachesOwnRowsOnly()) {
            $query->whereIn('bills.bill_student_id', $this->studentsOf($reach));
        } elseif ($student === null) {
            $query->whereRaw('1 = 0');
        } else {
            $query->where('bills.bill_student_id', $student->student_id);
        }

        if (isset($filters['dateFrom'])) {
            $query->whereDate('payments.payment_paid_at', '>=', $filters['dateFrom']);
        }

        if (isset($filters['dateTo'])) {
            $query->whereDate('payments.payment_paid_at', '<=', $filters['dateTo']);
        }

        if (isset($filters['channelCode'])) {
            $query->whereIn('payments.payment_channel', $filters['channelCode']);
        }

        return $query->paginate(perPage: $limit, page: $page);
    }

    /**
     * Start a payment for one bill of the signed-in student.
     *
     * @param  array<string, mixed>  $input
     * @return array{status: string, payment: ?object}
     */
    public function create(User $user, array $input): array
    {
        $student = $this->student($user);

        if ($student === null) {
            return ['status' => 'no_student', 'payment' => null];
        }

        if (! PaymentChannel::isKnown($input['channelCode'])) {
            return ['status' => 'unknown_channel', 'payment' => null];
        }

        $bill = DB::table('bills')->where('bill_id', $input['billId'])->first();

        if ($bill === null) {
            return ['status' => 'bill_missing', 'payment' => null];
        }

        // A person may only pay their own bill; another student's bill is refused, not
        // silently settled.
        if ($bill->bill_student_id !== $student->student_id) {
            return ['status' => 'not_owner', 'payment' => null];
        }

        if ((float) $bill->bill_remaining <= 0) {
            return ['status' => 'settled', 'payment' => null];
        }

        $periodCode = $this->periodCode($bill->bill_academic_period_id);
        $sequence = DB::table('payments')
            ->where('payment_invoice_number', 'like', 'PAY/'.$periodCode.'/%')
            ->count() + 1;

        $paymentId = 'pay_'.$periodCode.'_'.str_pad((string) $sequence, 7, '0', STR_PAD_LEFT);
        $invoice = 'PAY/'.$periodCode.'/'.str_pad((string) $sequence, 7, '0', STR_PAD_LEFT);

        DB::table('payments')->insert([
            'payment_id' => $paymentId,
            'payment_bill_id' => $bill->bill_id,
            'payment_invoice_number' => $invoice,
            'payment_channel' => $input['channelCode'],
            'payment_total' => $bill->bill_remaining,
            'payment_status' => 'MENUNGGU',
            'payment_paid_at' => null,
            'payment_voucher_code' => $input['voucherCode'] ?? null,
            'payment_deposit_used' => 0,
        ]);

        return ['status' => 'created', 'payment' => $this->find($paymentId)];
    }

    /**
     * One row, or null when the id is unknown.
     */
    public function find(string $paymentId): ?object
    {
        return DB::table('payments')->where('payment_id', $paymentId)->first();
    }

    /**
     * The student record behind a signed-in account, or null for a staff account.
     */
    public function student(User $user): ?object
    {
        return DB::table('students')->where('student_user_id', $user->user_id)->first();
    }

    /**
     * The students of the programmes a scope reaches, as a subquery the list filters on.
     */
    private function studentsOf(RowReach $reach): Builder
    {
        return DB::table('students')
            ->select('student_id')
            ->whereIn('student_study_program_id', $reach->studyProgramsOrNothing());
    }

    /**
     * The five-digit period code the invoice carries (`prd_20261` -> `20261`).
     */
    private function periodCode(string $periodId): string
    {
        return str_contains($periodId, '_')
            ? substr($periodId, strpos($periodId, '_') + 1)
            : $periodId;
    }

    /**
     * The shape from the contract's Payment schema.
     *
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'paymentId' => $row->payment_id,
            'billId' => $row->payment_bill_id,
            'invoiceNumber' => $row->payment_invoice_number,
            'channelCode' => $row->payment_channel,
            'total' => (float) $row->payment_total,
            'status' => $row->payment_status,
            'paidAt' => $row->payment_paid_at === null
                ? null
                : date(DATE_ATOM, strtotime((string) $row->payment_paid_at)),
            'voucherCode' => $row->payment_voucher_code,
            'depositUsed' => (float) $row->payment_deposit_used,
        ];
    }
}
