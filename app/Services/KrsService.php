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

    private function find(object $student, object $period): ?object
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

    private function periodStartYear(object $period): int
    {
        $start = (string) ($period->academic_period_start ?? '');

        if ($start !== '') {
            return (int) substr($start, 0, 4);
        }

        return (int) substr((string) $period->academic_period_name, 0, 4);
    }
}
