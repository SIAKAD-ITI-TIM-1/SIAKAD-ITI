<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The KRS: one plan per student and academic period, and the classes inside it.
 *
 * The credit limit is the tiered rule from CR-2026-01.1. Semesters 1 to 4 use the
 * study programme package of 20 credits; from semester 5 the limit is 24 when the
 * last IPS reached 3.00 and 20 otherwise. The last IPS comes from
 * `student_periods`, which M04 owns — while that table does not exist the reading
 * is "no IPS yet", which keeps the stricter 20 instead of handing out credits the
 * rules do not yet prove.
 */
class KrsService
{
    public const MAX_CREDITS_PACKAGE = 20;

    public const MAX_CREDITS_WITH_IPS = 24;

    public const MAX_CREDITS_SEMESTER_FROM = 5;

    public const IPS_THRESHOLD = 3.00;

    /** Up to this semester the NRP parity names the half of a course (BR-030). */
    public const PARITY_SEMESTER_UNTIL = 4;

    /** The two answers the advisor may give on a plan (BR-030, BR-031). */
    public const DECISION_APPROVED = 'APPROVED';

    public const DECISION_REJECTED = 'REJECTED';

    public function __construct(
        private readonly GradeService $grades,
        private readonly PrerequisiteChecker $prerequisites,
    ) {}

    /**
     * The student record behind a signed-in account, or null for an account that
     * only holds a staff role.
     */
    public function student(User $user): ?object
    {
        return DB::table('students')->where('student_user_id', $user->user_id)->first();
    }

    /**
     * The one period marked active; the database keeps at most one.
     */
    public function activePeriod(): ?object
    {
        return DB::table('academic_periods')->where('academic_period_is_active', true)->first();
    }

    /**
     * Which semester of study a period means for this student.
     *
     * Entry year to period year counts two semesters per academic year, and the
     * period type decides whether the odd or the even one is running. A period
     * before the entry year still answers the first semester rather than zero.
     */
    public function semesterNumber(object $student, object $period): int
    {
        $years = $this->periodStartYear($period) - (int) $student->student_entry_year;
        $semester = $years * 2 + ($period->academic_period_type === 'GANJIL' ? 1 : 2);

        return max(1, $semester);
    }

    /**
     * The credit limit for that semester, with the tier above the package only when
     * the last IPS proves it.
     */
    public function maxCredits(int $semesterNumber, ?float $lastIps = null): int
    {
        if ($semesterNumber < self::MAX_CREDITS_SEMESTER_FROM) {
            return self::MAX_CREDITS_PACKAGE;
        }

        if ($lastIps !== null && $lastIps >= self::IPS_THRESHOLD) {
            return self::MAX_CREDITS_WITH_IPS;
        }

        return self::MAX_CREDITS_PACKAGE;
    }

    /**
     * The plan for this student in this period, created as a draft the first time
     * it is asked for.
     *
     * The contract has no endpoint that creates a KRS, and the screens start from
     * the plan, so the read creates the draft once. The unique index on
     * (student, period) decides a race between two tabs.
     */
    public function currentOrCreate(object $student, object $period): object
    {
        $existing = $this->find($student, $period);

        if ($existing !== null) {
            return $existing;
        }

        try {
            DB::table('krs')->insert([
                'krs_id' => 'krs_'.Str::ulid(),
                'krs_student_id' => $student->student_id,
                'krs_academic_period_id' => $period->academic_period_id,
                'krs_total_sks' => 0,
                'krs_max_sks' => $this->maxCredits($this->semesterNumber($student, $period)),
                'krs_has_above_semester_item' => false,
                'krs_status' => 'DRAFT',
            ]);
        } catch (QueryException $e) {
            // Another request created the same plan between the read and the insert.
            if (! str_contains($e->getMessage(), 'krs_student_period_unique')) {
                throw $e;
            }
        }

        return $this->find($student, $period);
    }

    /**
     * Every plan this student has, newest period first.
     *
     * @return list<object>
     */
    public function history(object $student): array
    {
        return DB::table('krs')
            ->join('academic_periods', 'academic_periods.academic_period_id', '=', 'krs.krs_academic_period_id')
            ->where('krs.krs_student_id', $student->student_id)
            ->orderByDesc('academic_periods.academic_period_start')
            ->orderByDesc('krs.krs_id')
            ->select('krs.*')
            ->get()
            ->all();
    }

    /**
     * The shape from the contract's Krs schema.
     *
     * @return array<string, mixed>
     */
    public function present(object $krs): array
    {
        return [
            'krsId' => $krs->krs_id,
            'studentId' => $krs->krs_student_id,
            'academicPeriodId' => $krs->krs_academic_period_id,
            'totalCredits' => (int) $krs->krs_total_sks,
            'maxCredits' => (int) $krs->krs_max_sks,
            'status' => $krs->krs_status,
            'validatedBy' => $krs->krs_validated_by,
            'validatedAt' => $krs->krs_validated_at === null
                ? null
                : date(DATE_ATOM, strtotime((string) $krs->krs_validated_at)),
            'note' => $krs->krs_note,
            'items' => $this->items($krs),
        ];
    }

    /**
     * The plan this student owns with this id, or null when the id belongs to
     * somebody else. A plan that is not theirs is answered exactly like a plan that
     * does not exist, so the endpoint never confirms another student's plan.
     */
    public function owned(object $student, string $krsId): ?object
    {
        return DB::table('krs')
            ->where('krs_id', $krsId)
            ->where('krs_student_id', $student->student_id)
            ->first();
    }

    /**
     * Put one class into a draft plan.
     *
     * The order of the checks is the order the contract answers in: a plan that is
     * no longer a draft is a state conflict, an unknown class or a class from
     * another period is refused before anything is written, and a repeated class is
     * a duplicate. Only then does the credit limit decide.
     *
     * @return array{result: string, itemId?: string, total?: int, max?: int, requested?: int}
     */
    public function addItem(object $krs, string $classId): array
    {
        if ($krs->krs_status !== 'DRAFT') {
            return ['result' => 'locked'];
        }

        $class = DB::table('classes')
            ->join('courses', 'courses.course_id', '=', 'classes.class_course_id')
            ->where('classes.class_id', $classId)
            ->select(
                'classes.class_id',
                'classes.class_academic_period_id',
                'classes.class_parallel_code',
                'classes.class_course_id',
                'courses.course_sks',
            )
            ->first();

        if ($class === null) {
            return ['result' => 'class_missing'];
        }

        if ($class->class_academic_period_id !== $krs->krs_academic_period_id) {
            return ['result' => 'other_period'];
        }

        $duplicate = DB::table('krs_items')
            ->where('krs_item_krs_id', $krs->krs_id)
            ->where('krs_item_class_id', $classId)
            ->exists();

        if ($duplicate) {
            return ['result' => 'duplicate'];
        }

        // BR-030: in the first four semesters the NRP parity names the half of a course
        // the student may take; the other half waits for the advisor's approval, which is
        // the same approval the above-semester rule asks for.
        if ($class->class_parallel_code !== null && $this->breaksParity($krs, $class->class_parallel_code)) {
            return ['result' => 'parity'];
        }

        // BR-034: the courses this one requires must already be passed, read through
        // GradeReader because a grade belongs to M04 (issue #166).
        $unmet = $this->prerequisites->unmet($krs->krs_student_id, $class->class_course_id);

        if ($unmet !== null) {
            return ['result' => 'prerequisite', 'required' => $unmet];
        }

        $requested = (int) $krs->krs_total_sks + (int) $class->course_sks;
        $max = (int) $krs->krs_max_sks;

        if ($requested > $max) {
            return ['result' => 'over_limit', 'requested' => $requested, 'max' => $max];
        }

        $itemId = 'kri_'.Str::ulid();

        try {
            DB::transaction(function () use ($itemId, $krs, $classId, $class) {
                DB::table('krs_items')->insert([
                    'krs_item_id' => $itemId,
                    'krs_item_krs_id' => $krs->krs_id,
                    'krs_item_class_id' => $classId,
                    'krs_item_sks' => (int) $class->course_sks,
                ]);

                $this->recalculate($krs);
            });
        } catch (QueryException $e) {
            // Two requests added the same class at once; the unique index decides.
            if (str_contains($e->getMessage(), 'krs_items_krs_class_unique')) {
                return ['result' => 'duplicate'];
            }

            throw $e;
        }

        $fresh = DB::table('krs')->where('krs_id', $krs->krs_id)->first();

        return [
            'result' => 'added',
            'itemId' => $itemId,
            'total' => (int) $fresh->krs_total_sks,
            'max' => (int) $fresh->krs_max_sks,
        ];
    }

    /**
     * Take one class out of a draft plan. False when the item is not in this plan.
     */
    public function removeItem(object $krs, string $krsItemId): bool
    {
        $exists = DB::table('krs_items')
            ->where('krs_item_krs_id', $krs->krs_id)
            ->where('krs_item_id', $krsItemId)
            ->exists();

        if (! $exists) {
            return false;
        }

        DB::transaction(function () use ($krs, $krsItemId) {
            DB::table('krs_items')->where('krs_item_id', $krsItemId)->delete();

            $this->recalculate($krs);
        });

        return true;
    }

    /**
     * Rewrite the credits and the above-semester flag from the items on the plan.
     *
     * The flag means "at least one course from a semester above the student's own",
     * which is the fact the advisor approval in FR-006 hangs on.
     */
    public function recalculate(object $krs): void
    {
        $semester = $this->semesterOf($krs);

        $row = DB::table('krs_items')
            ->join('classes', 'classes.class_id', '=', 'krs_items.krs_item_class_id')
            ->join('courses', 'courses.course_id', '=', 'classes.class_course_id')
            ->where('krs_items.krs_item_krs_id', $krs->krs_id)
            ->selectRaw('coalesce(sum(krs_items.krs_item_sks), 0) as total')
            ->selectRaw('coalesce(bool_or(courses.course_semester > ?), false) as above', [$semester])
            ->first();

        DB::table('krs')->where('krs_id', $krs->krs_id)->update([
            'krs_total_sks' => (int) $row->total,
            'krs_has_above_semester_item' => in_array($row->above, [true, 't', '1', 1], true),
        ]);
    }

    /**
     * Submit a draft plan for the advisor.
     *
     * The rules are the ones the issue states: an empty plan is refused, a plan that
     * is no longer a draft is a state conflict, and a period outside its KRS window
     * closes the door. A plan carrying a course from a semester above the student's own
     * is refused until the advisor approves it (BR-031). The per-programme windows in
     * `krs_windows` (M02, T11) will replace the period-level deadline once that table
     * exists.
     */
    public function submit(object $krs, object $period): array
    {
        if ($krs->krs_status !== 'DRAFT') {
            return ['status' => 'locked', 'full' => []];
        }

        $items = DB::table('krs_items')->where('krs_item_krs_id', $krs->krs_id)->count();

        if ($items === 0) {
            return ['status' => 'empty', 'full' => []];
        }

        if (! $this->windowOpen($period)) {
            return ['status' => 'window_closed', 'full' => []];
        }

        // CR-2026-10 Paket B: the seats are taken here, not when an item is added, so a
        // draft can be filled and emptied freely. The class rows are locked inside the
        // transaction, which is what makes two submissions for the last seat serialise.
        return DB::transaction(function () use ($krs) {
            $fresh = DB::table('krs')->where('krs_id', $krs->krs_id)->lockForUpdate()->first();

            if ($fresh === null || $fresh->krs_status !== 'DRAFT') {
                return ['status' => 'locked', 'full' => []];
            }

            // BR-031: the submit is the moment the missing permission is caught, so a
            // refused plan stays a draft and the advisor can still approve it.
            if ($fresh->krs_has_above_semester_item && $fresh->krs_advisor_approved_at === null) {
                return ['status' => 'not_approved', 'full' => []];
            }

            $seats = $this->takeSeats($fresh);

            if ($seats['status'] === 'full') {
                return ['status' => 'full', 'full' => $seats['full']];
            }

            DB::table('krs')->where('krs_id', $krs->krs_id)->update(['krs_status' => 'SUBMITTED']);

            return ['status' => 'submitted', 'full' => []];
        });
    }

    /**
     * Validate a submitted plan (POST /krs/{krsId}/validate).
     *
     * Only a plan waiting for the advisor can be validated. Seats were taken at submit,
     * so the counter does not move here; the validator is the lecturer behind the
     * account, and an administrator without a lecturer record validates as null.
     *
     * @return string validated|locked|missing
     */
    public function validate(string $krsId, ?string $lecturerId): string
    {
        return DB::transaction(function () use ($krsId, $lecturerId) {
            $krs = DB::table('krs')->where('krs_id', $krsId)->lockForUpdate()->first();

            if ($krs === null) {
                return 'missing';
            }

            if ($krs->krs_status !== 'SUBMITTED') {
                return 'locked';
            }

            DB::table('krs')->where('krs_id', $krsId)->update([
                'krs_status' => 'VALIDATED',
                'krs_validated_by' => $lecturerId,
                'krs_validated_at' => now(),
            ]);

            // A grade row exists only for a class the student is really enrolled in
            // (ERD T19), and enrolment is what a validation signs. Opening the rows here
            // keeps GET /grades a read: it never has to invent a row it cannot see.
            $this->grades->openFor($krs);

            return 'validated';
        });
    }

    /**
     * Cancel a validation (POST /krs/{krsId}/unvalidate).
     *
     * The plan goes back to DRAFT, which is what lets the student edit it again
     * (BR-T1-006), and the seats it held are returned (CR-2026-10 Paket B).
     *
     * @return string unvalidated|locked|missing
     */
    public function unvalidate(string $krsId): string
    {
        return DB::transaction(function () use ($krsId) {
            $krs = DB::table('krs')->where('krs_id', $krsId)->lockForUpdate()->first();

            if ($krs === null) {
                return 'missing';
            }

            if ($krs->krs_status !== 'VALIDATED') {
                return 'locked';
            }

            // The untouched grade rows go with the cancelled validation; a row a lecturer
            // already wrote scores in stays, because the work in it is not the plan's.
            $this->grades->withdrawFor($krs);

            $this->releaseSeats($krs);

            DB::table('krs')->where('krs_id', $krsId)->update([
                'krs_status' => 'DRAFT',
                'krs_validated_by' => null,
                'krs_validated_at' => null,
            ]);

            return 'unvalidated';
        });
    }

    /**
     * Record the advisor's decision on a plan (POST /krs/{krsId}/advisor-approval).
     *
     * One decision covers both rules the endpoint serves: a course from a semester above
     * the student's own (BR-031) and a class outside the NRP parity in the first four
     * semesters (BR-030). Rejecting a plan that was already approved takes the approval
     * away again, because the advisor speaks once per plan. A validated plan is refused:
     * the decision belongs to a plan that is still on its way to validation.
     *
     * @return string decided|locked|missing
     */
    public function decide(string $krsId, string $lecturerId, string $decision, ?string $note): string
    {
        return DB::transaction(function () use ($krsId, $lecturerId, $decision, $note) {
            $krs = DB::table('krs')->where('krs_id', $krsId)->lockForUpdate()->first();

            if ($krs === null) {
                return 'missing';
            }

            if ($krs->krs_status === 'VALIDATED') {
                return 'locked';
            }

            $approved = $decision === self::DECISION_APPROVED;

            $row = [
                'krs_advisor_approved_by' => $approved ? $lecturerId : null,
                'krs_advisor_approved_at' => $approved ? now() : null,
            ];

            // The note is rewritten only when the caller sent one, so an approval without
            // a remark keeps whatever the advisor wrote last time.
            if ($note !== null) {
                $row['krs_note'] = $note;
            }

            DB::table('krs')->where('krs_id', $krsId)->update($row);

            return 'decided';
        });
    }

    /**
     * Give back one seat per item of a plan that is no longer holding them. Public so the
     * tests can prove the counter, and so a future cancellation path reuses one rule.
     */
    public function releaseSeats(object $krs): void
    {
        $classIds = DB::table('krs_items')
            ->where('krs_item_krs_id', $krs->krs_id)
            ->pluck('krs_item_class_id')
            ->all();

        if ($classIds === []) {
            return;
        }

        DB::table('classes')->whereIn('class_id', $classIds)->lockForUpdate()->get(['class_id']);

        foreach ($classIds as $classId) {
            DB::table('classes')
                ->where('class_id', $classId)
                ->where('class_enrolled_count', '>', 0)
                ->decrement('class_enrolled_count');
        }
    }

    /**
     * Take one seat per class of the plan, or report the classes that are full.
     *
     * @return array{status: string, full: list<string>}
     */
    private function takeSeats(object $krs): array
    {
        $rows = DB::table('krs_items')
            ->join('classes', 'classes.class_id', '=', 'krs_items.krs_item_class_id')
            ->join('courses', 'courses.course_id', '=', 'classes.class_course_id')
            ->where('krs_items.krs_item_krs_id', $krs->krs_id)
            ->orderBy('courses.course_code')
            ->get(['classes.class_id', 'courses.course_code']);

        if ($rows->isEmpty()) {
            return ['status' => 'taken', 'full' => []];
        }

        $locked = DB::table('classes')
            ->whereIn('class_id', $rows->pluck('class_id')->all())
            ->lockForUpdate()
            ->get(['class_id', 'class_quota', 'class_enrolled_count'])
            ->keyBy('class_id');

        $full = [];

        foreach ($rows as $row) {
            $class = $locked[$row->class_id];
            $quota = $class->class_quota === null ? null : (int) $class->class_quota;

            if ($quota !== null && (int) $class->class_enrolled_count >= $quota) {
                $full[] = $row->course_code;
            }
        }

        if ($full !== []) {
            return ['status' => 'full', 'full' => $full];
        }

        foreach ($rows as $row) {
            DB::table('classes')->where('class_id', $row->class_id)->increment('class_enrolled_count');
        }

        return ['status' => 'taken', 'full' => []];
    }

    /**
     * Whether the period is inside its KRS window right now. A phase with no
     * deadline set stays open until somebody sets one.
     */
    public function windowOpen(object $period): bool
    {
        if (! (bool) $period->academic_period_is_krs_phase) {
            return false;
        }

        $deadline = $period->academic_period_krs_regular_deadline;

        return $deadline === null || now()->lessThanOrEqualTo($deadline);
    }

    /**
     * The plan of this student in this period, or null.
     *
     * Public because CR-2026-08.3 needs a read that does not create: an advisor or an
     * administrator looking at somebody else's plan must not leave a draft behind, so the
     * controller asks for the existing row instead of calling currentOrCreate().
     */
    public function find(object $student, object $period): ?object
    {
        return DB::table('krs')
            ->where('krs_student_id', $student->student_id)
            ->where('krs_academic_period_id', $period->academic_period_id)
            ->first();
    }

    /**
     * The chosen classes, with the details the KRS screen prints.
     *
     * @return list<array<string, mixed>>
     */
    private function items(object $krs): array
    {
        return DB::table('krs_items')
            ->join('classes', 'classes.class_id', '=', 'krs_items.krs_item_class_id')
            ->join('courses', 'courses.course_id', '=', 'classes.class_course_id')
            ->join('lecturers', 'lecturers.lecturer_id', '=', 'classes.class_lecturer_id')
            ->where('krs_items.krs_item_krs_id', $krs->krs_id)
            ->orderBy('courses.course_code')
            ->orderBy('classes.class_name')
            ->select(
                'krs_items.krs_item_id',
                'krs_items.krs_item_class_id',
                'krs_items.krs_item_sks',
                'classes.class_name',
                'classes.class_day',
                'classes.class_start_time',
                'classes.class_end_time',
                'classes.class_room',
                'courses.course_code',
                'courses.course_name',
                'lecturers.lecturer_full_name',
            )
            ->get()
            ->map(fn (object $row) => [
                'krsItemId' => $row->krs_item_id,
                'classId' => $row->krs_item_class_id,
                'courseCode' => $row->course_code,
                'courseName' => $row->course_name,
                'className' => $row->class_name,
                'credits' => (int) $row->krs_item_sks,
                'day' => $row->class_day,
                'startTime' => $row->class_start_time,
                'endTime' => $row->class_end_time,
                'room' => $row->class_room,
                'lecturerName' => $row->lecturer_full_name,
            ])
            ->all();
    }

    /**
     * Whether the class sits in the half of the course this student may not take yet.
     *
     * BR-030 only speaks about semesters 1 to 4: from the fifth semester the class is
     * free. A class with no parallel code, or a NIM whose last character is not a digit,
     * leaves the rule silent rather than guessing a parity.
     */
    private function breaksParity(object $krs, string $classCode): bool
    {
        if ($krs->krs_advisor_approved_at !== null) {
            return false;
        }

        if ($this->semesterOf($krs) > self::PARITY_SEMESTER_UNTIL) {
            return false;
        }

        $nim = (string) DB::table('students')->where('student_id', $krs->krs_student_id)->value('student_nim');
        $last = substr($nim, -1);

        if ($last === '' || ! ctype_digit($last)) {
            return false;
        }

        return $classCode !== ((int) $last % 2 === 1 ? 'A' : 'B');
    }

    /**
     * Which semester of study a stored plan belongs to.
     */
    private function semesterOf(object $krs): int
    {
        $student = DB::table('students')->where('student_id', $krs->krs_student_id)->first();
        $period = DB::table('academic_periods')->where('academic_period_id', $krs->krs_academic_period_id)->first();

        return ($student !== null && $period !== null)
            ? $this->semesterNumber($student, $period)
            : 1;
    }

    private function periodStartYear(object $period): int
    {
        $start = (string) ($period->academic_period_start ?? '');

        if ($start !== '') {
            return (int) substr($start, 0, 4);
        }

        return (int) substr((string) $period->academic_period_name, 0, 4);
    }
}
