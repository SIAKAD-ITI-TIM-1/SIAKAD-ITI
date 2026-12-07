<?php

namespace App\Services;

use App\Models\User;
use App\Support\Concerns\NarrowsByScope;
use App\Support\RowReach;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Bills behind FR-T1-028 and FR-T1-059 (ERD T22).
 *
 * A student reads their own bills; a scope that reaches a study programme reads the bills
 * of that programme's students, and only UNIVERSITY reads every row (CR-2026-10 Paket A).
 * The row belongs to a student, so the student's programme is what places it.
 *
 * The Uang SKS bill is issued from a stored KRS: FR-T1-059 AC 1 says it is born only after
 * the KRS is stored and keeps the KRS it came from, and AC 2 fixes the amount at the
 * credits taken times the rate per credit. "Stored" is read as a plan past DRAFT — a draft
 * is not a plan yet — and the contract declares 422 rather than the 409 the requirement
 * asks for on this path, so a request before the plan is stored is answered 422. The
 * difference from FR-T1-059 AC 6 is recorded for a change request in the pull request.
 *
 * The group code and name are this module's constants because the contract's
 * BillFromKrsInput carries neither: a bill born this way is always the SKS one.
 */
class BillService
{
    use NarrowsByScope;

    public const GROUP_CODE_SKS = 'SKS';

    public const GROUP_NAME_SKS = 'Uang SKS';

    /**
     * The rows the caller may read.
     */
    public function listFor(User $user, int $page, int $limit): LengthAwarePaginator
    {
        $student = $this->student($user);

        $query = DB::table('bills')
            ->orderByDesc('bill_due_date')
            ->orderByDesc('bill_id');

        // How far `bills.view` reaches (CR-2026-10 Paket A).
        $reach = $this->rowReach($user, 'bills.view');

        if ($reach->reachesAll()) {
            // Nothing to narrow.
        } elseif (! $reach->reachesOwnRowsOnly()) {
            $query->whereIn('bill_student_id', $this->studentsOf($reach));
        } elseif ($student === null) {
            // A role without a student record has nothing of its own to read.
            $query->whereRaw('1 = 0');
        } else {
            $query->where('bill_student_id', $student->student_id);
        }

        return $query->paginate(perPage: $limit, page: $page);
    }

    /**
     * Issue the Uang SKS bill of one stored KRS.
     *
     * @param  array<string, mixed>  $input
     * @return array{status: string, bill: ?object}
     */
    public function issueFromKrs(array $input): array
    {
        $krs = DB::table('krs')->where('krs_id', $input['krsId'])->first();

        if ($krs === null || $krs->krs_status === 'DRAFT') {
            return ['status' => 'not_stored', 'bill' => null];
        }

        $duplicate = DB::table('bills')
            ->where('bill_student_id', $krs->krs_student_id)
            ->where('bill_academic_period_id', $krs->krs_academic_period_id)
            ->where('bill_group_code', self::GROUP_CODE_SKS)
            ->exists();

        if ($duplicate) {
            return ['status' => 'duplicate', 'bill' => null];
        }

        $amount = round((int) $krs->krs_total_sks * (float) $input['ratePerCredit'], 2);

        $billId = $this->nextBillId($krs->krs_academic_period_id);

        DB::table('bills')->insert([
            'bill_id' => $billId,
            'bill_student_id' => $krs->krs_student_id,
            'bill_academic_period_id' => $krs->krs_academic_period_id,
            'bill_group_code' => self::GROUP_CODE_SKS,
            'bill_group_name' => self::GROUP_NAME_SKS,
            'bill_amount' => $amount,
            'bill_remaining' => $amount,
            'bill_status' => 'UNPAID',
            'bill_scheme' => 'SKS',
            'bill_source_krs_id' => $krs->krs_id,
            'bill_third_party_name' => null,
            'bill_due_date' => $input['dueDate'],
            'bill_installment_allowed' => false,
        ]);

        return ['status' => 'created', 'bill' => $this->find($billId)];
    }

    /**
     * One row, or null when the id is unknown.
     */
    public function find(string $billId): ?object
    {
        return DB::table('bills')->where('bill_id', $billId)->first();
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
     * A bill id that carries the period and a running number, the shape the contract
     * example shows (`bil_20261_001`).
     */
    private function nextBillId(string $periodId): string
    {
        $periodCode = str_contains($periodId, '_')
            ? substr($periodId, strpos($periodId, '_') + 1)
            : $periodId;

        $sequence = DB::table('bills')->where('bill_academic_period_id', $periodId)->count() + 1;

        return 'bil_'.$periodCode.'_'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * The shape from the contract's Bill schema.
     *
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'billId' => $row->bill_id,
            'studentId' => $row->bill_student_id,
            'academicPeriodId' => $row->bill_academic_period_id,
            'groupCode' => $row->bill_group_code,
            'groupName' => $row->bill_group_name,
            'amount' => (float) $row->bill_amount,
            'remaining' => (float) $row->bill_remaining,
            'status' => $row->bill_status,
            'dueDate' => substr((string) $row->bill_due_date, 0, 10),
            'installmentAllowed' => (bool) $row->bill_installment_allowed,
        ];
    }
}
