<?php

namespace App\Services;

use App\Models\User;
use App\Support\Concerns\NarrowsByScope;
use App\Support\QueryFilter;
use App\Support\RowReach;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The three-level leave chain behind FR-T1-060 (SRS FR-053).
 *
 * A request walks one way only: the advisor, then the head of programme, then academic
 * affairs. Each stage may approve or reject, and a rejection at any stage ends the
 * chain and keeps the note that explains it. The stage a request may enter is decided by
 * the status it already carries, not by what the caller sends — a stage that arrives
 * early is refused while the row stays untouched.
 *
 * The third approval is what puts the student on leave (AC 4), because until academic
 * affairs signs off the student is still attending.
 *
 * Scope: a student reads and files their own requests; the three approving roles read
 * every request. That is wider than an advisor's own advisees, and it is the honest
 * shape for now — the advisor-to-student link the ERD keeps in `student_periods` does
 * not exist yet, so there is nothing to narrow it with.
 */
class LeaveService
{
    use NarrowsByScope;

    public const KIND_CUTI = 'CUTI';

    public const STATUS_SUBMITTED = 'DIAJUKAN';

    public const STATUS_ADVISOR = 'DISETUJUI_PA';

    public const STATUS_KAPRODI = 'DISETUJUI_KAPRODI';

    public const STATUS_BAAK = 'DISETUJUI_BAAK';

    public const STATUS_REJECTED = 'DITOLAK';

    public const STAGE_ADVISOR = 'PA';

    public const STAGE_KAPRODI = 'KAPRODI';

    public const STAGE_BAAK = 'BAAK';

    public const DECISION_APPROVED = 'APPROVED';

    public const DECISION_REJECTED = 'REJECTED';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_SUBMITTED,
        self::STATUS_ADVISOR,
        self::STATUS_KAPRODI,
        self::STATUS_BAAK,
        self::STATUS_REJECTED,
    ];

    /** @var list<string> */
    public const STAGES = [self::STAGE_ADVISOR, self::STAGE_KAPRODI, self::STAGE_BAAK];

    /** A request in one of these states is still on its way; a second one is refused. */
    private const OPEN_STATUSES = [self::STATUS_SUBMITTED, self::STATUS_ADVISOR, self::STATUS_KAPRODI];

    /** The status a stage must find before it may decide. */
    private const STAGE_PREVIOUS = [
        self::STAGE_ADVISOR => self::STATUS_SUBMITTED,
        self::STAGE_KAPRODI => self::STATUS_ADVISOR,
        self::STAGE_BAAK => self::STATUS_KAPRODI,
    ];

    /** The status a stage leaves behind when it approves. */
    private const STAGE_RESULT = [
        self::STAGE_ADVISOR => self::STATUS_ADVISOR,
        self::STAGE_KAPRODI => self::STATUS_KAPRODI,
        self::STAGE_BAAK => self::STATUS_BAAK,
    ];

    /** The role that owns each stage. The route admits all three; the stage names one. */
    public const STAGE_ROLE = [
        self::STAGE_ADVISOR => 'ACADEMIC_ADVISOR',
        self::STAGE_KAPRODI => 'KAPRODI',
        self::STAGE_BAAK => 'BAAK',
    ];

    /** The column pair a stage fills when it approves. */
    private const STAGE_COLUMNS = [
        self::STAGE_ADVISOR => ['leave_request_advisor_approved_by', 'leave_request_advisor_approved_at'],
        self::STAGE_KAPRODI => ['leave_request_kaprodi_approved_by', 'leave_request_kaprodi_approved_at'],
        self::STAGE_BAAK => ['leave_request_baak_approved_by', 'leave_request_baak_approved_at'],
    ];

    /**
     * The requests the caller may read.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listFor(User $user, array $filters, int $page, int $limit): LengthAwarePaginator
    {
        $student = $this->student($user);

        $query = $this->withPeriod();

        // How far `leaves.view` reaches (CR-2026-10 Paket A): every request, the requests of the
        // programmes the assignment names, or only the caller's own.
        $reach = $this->rowReach($user, 'leaves.view');

        if ($reach->reachesAll()) {
            // Nothing to narrow.
        } elseif (! $reach->reachesOwnRowsOnly()) {
            $query->whereIn('leave_requests.leave_request_student_id', $this->studentsOf($reach));
        } else {
            $student === null
                ? $query->whereRaw('1 = 0')
                : $query->where('leave_requests.leave_request_student_id', $student->student_id);
        }

        if (($statuses = QueryFilter::enums($filters, 'status', self::STATUSES)) !== null) {
            $query->whereIn('leave_requests.leave_request_status', $statuses);
        }

        if (($periods = QueryFilter::ids($filters, 'academicPeriodId')) !== null) {
            $query->whereIn('leave_requests.leave_request_academic_period_id', $periods);
        }

        return $query
            ->orderByDesc('academic_periods.academic_period_start')
            ->orderByDesc('leave_requests.leave_request_id')
            ->paginate(perPage: $limit, page: $page);
    }

    /**
     * File one request for the signed-in student.
     *
     * @param  array<string, mixed>  $input
     * @return array{status: string, leave: ?object}
     */
    public function create(object $student, array $input): array
    {
        $open = DB::table('leave_requests')
            ->where('leave_request_student_id', $student->student_id)
            ->where('leave_request_academic_period_id', $input['academicPeriodId'])
            ->whereIn('leave_request_status', self::OPEN_STATUSES)
            ->exists();

        if ($open) {
            return ['status' => 'open_request_exists', 'leave' => null];
        }

        $leaveId = 'lve_'.Str::ulid();

        DB::table('leave_requests')->insert([
            'leave_request_id' => $leaveId,
            'leave_request_student_id' => $student->student_id,
            'leave_request_academic_period_id' => $input['academicPeriodId'],
            'leave_request_kind' => self::KIND_CUTI,
            'leave_request_start_semester' => (int) $input['startSemester'],
            'leave_request_reason' => $input['reason'],
            'leave_request_status' => self::STATUS_SUBMITTED,
        ]);

        return ['status' => 'created', 'leave' => $this->find($leaveId)];
    }

    /**
     * Decide one stage.
     *
     * @return array{status: string, leave: ?object}
     */
    public function decide(User $user, string $leaveId, string $stage, string $decision, ?string $note): array
    {
        return DB::transaction(function () use ($user, $leaveId, $stage, $decision, $note) {
            $row = DB::table('leave_requests')
                ->where('leave_request_id', $leaveId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return ['status' => 'missing', 'leave' => null];
            }

            if (in_array($row->leave_request_status, [self::STATUS_BAAK, self::STATUS_REJECTED], true)) {
                return ['status' => 'finished', 'leave' => null];
            }

            if ($row->leave_request_status !== self::STAGE_PREVIOUS[$stage]) {
                return ['status' => 'out_of_order', 'leave' => null];
            }

            if ($decision === self::DECISION_REJECTED) {
                DB::table('leave_requests')->where('leave_request_id', $leaveId)->update([
                    'leave_request_status' => self::STATUS_REJECTED,
                    'leave_request_rejection_note' => $note,
                ]);

                return ['status' => 'decided', 'leave' => $this->find($leaveId)];
            }

            [$byColumn, $atColumn] = self::STAGE_COLUMNS[$stage];

            DB::table('leave_requests')->where('leave_request_id', $leaveId)->update([
                'leave_request_status' => self::STAGE_RESULT[$stage],
                $byColumn => $user->user_id,
                $atColumn => now(),
            ]);

            // AC 4 of FR-T1-060: the student counts as on leave only after the third
            // approval; the first two stages leave the record as it was.
            if ($stage === self::STAGE_BAAK) {
                DB::table('students')
                    ->where('student_id', $row->leave_request_student_id)
                    ->update(['student_status' => 'CUTI']);
            }

            return ['status' => 'decided', 'leave' => $this->find($leaveId)];
        });
    }

    /**
     * One request with the details the contract lists, or null when the id is unknown.
     */
    public function find(string $leaveId): ?object
    {
        return $this->withPeriod()
            ->where('leave_requests.leave_request_id', $leaveId)
            ->first();
    }

    /**
     * The student record behind a signed-in account, or null for a staff account.
     */
    public function student(User $user): ?object
    {
        return DB::table('students')->where('student_user_id', $user->user_id)->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'leaveId' => $row->leave_request_id,
            'studentId' => $row->leave_request_student_id,
            'academicPeriodId' => $row->leave_request_academic_period_id,
            'kind' => $row->leave_request_kind,
            'startSemester' => (int) $row->leave_request_start_semester,
            'reason' => $row->leave_request_reason,
            'status' => $row->leave_request_status,
            'advisorApprovedAt' => $this->moment($row->leave_request_advisor_approved_at),
            'kaprodiApprovedAt' => $this->moment($row->leave_request_kaprodi_approved_at),
            'baakApprovedAt' => $this->moment($row->leave_request_baak_approved_at),
            'rejectionNote' => $row->leave_request_rejection_note,
        ];
    }

    private function moment(?string $value): ?string
    {
        return $value === null ? null : date(DATE_ATOM, strtotime($value));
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

    private function withPeriod(): Builder
    {
        return DB::table('leave_requests')
            ->join(
                'academic_periods',
                'academic_periods.academic_period_id',
                '=',
                'leave_requests.leave_request_academic_period_id',
            )
            ->select('leave_requests.*');
    }
}
