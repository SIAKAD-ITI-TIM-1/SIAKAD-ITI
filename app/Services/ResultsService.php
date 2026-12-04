<?php

namespace App\Services;

use App\Models\User;
use App\Support\GradeLetter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * KHS, transcript, and study progress (FR-T1-013, FR-T1-027).
 *
 * Only a LOCKED grade counts here: FR-T1-058 AC 3 says KHS and the transcript start using a
 * grade once it is locked, so a published-but-unlocked row stays out of every number below.
 *
 * A period whose questionnaires are not all answered is closed (BR-T1-012, FR-T1-026 AC 6).
 * Every reading in this class goes through `locked()`, so the closure applies to the KHS, the
 * transcript, the progress, the semester status, and the retake list at once — there is no
 * second door through which a closed period's numbers could leave.
 *
 * The transcript keeps one row per course, using the best attempt (BR-T1-055); IPS is the
 * weighted average of one period, IPK covers every locked grade of an open period, and IPK
 * lulus drops the courses that were not passed.
 */
class ResultsService
{
    /** SRS 5.3: the graduation floor, the minimum passing grade point, and the credit target. */
    public const GRADUATION_CREDITS = 144;

    public const MINIMUM_POINT = 2.00;

    /**
     * The closed periods of a student, read once per request: the KHS, the transcript, and the
     * progress each walk their rows several times.
     *
     * @var array<string, array<string, array{required: int, answered: int}>>
     */
    private array $closed = [];

    public function __construct(private readonly QuestionnaireService $questionnaires) {}

    /**
     * The student record behind a signed-in account, or null for a staff account.
     */
    public function student(User $user): ?object
    {
        return DB::table('students')->where('student_user_id', $user->user_id)->first();
    }

    /**
     * The running period, used when the caller names none.
     */
    public function activePeriodId(): ?string
    {
        return DB::table('academic_periods')
            ->where('academic_period_is_active', true)
            ->value('academic_period_id');
    }

    /**
     * One period of a student's locked grades, with the IPS of that period and the IPK that
     * leads to it.
     *
     * When the period is closed by an unanswered questionnaire the course rows stay — the
     * student took them, and hiding the plan would be a different lie — but the letter, the
     * point, the weight, and the IPS are withheld. IPK and IPK lulus are computed from the
     * open periods only, so a closed period cannot be read off the cumulative pair either.
     *
     * @return array<string, mixed>
     */
    public function khs(object $student, string $periodId): array
    {
        $closed = isset($this->closedPeriods($student->student_id)[$periodId]);
        $rows = $this->locked($student->student_id, $periodId, respectQuestionnaire: false);
        $all = $this->locked($student->student_id);

        return [
            'studentId' => $student->student_id,
            'academicPeriodId' => $periodId,
            'totalCredits' => (int) $rows->sum('course_sks'),
            'ips' => $closed ? null : $this->gradePointAverage($rows),
            // The contract wants a number, not null, for the cumulative pair; a student with
            // no open result yet has an IPK of zero, which is the truth and not a gap.
            'ipk' => $this->gradePointAverage($all) ?? 0.0,
            'ipkLulus' => $this->gradePointAverage($this->passed($all)) ?? 0.0,
            'lockedByQuestionnaire' => $closed,
            'items' => $rows->map(fn (object $row) => [
                'courseCode' => $row->course_code,
                'courseName' => $row->course_name,
                'credits' => (int) $row->course_sks,
                'letter' => $closed ? null : $row->grade_letter,
                'point' => $closed || $row->grade_point === null ? null : (float) $row->grade_point,
                'weight' => $closed || $row->grade_weight === null ? null : (float) $row->grade_weight,
                'status' => $row->grade_publish_status,
            ])->all(),
        ];
    }

    /**
     * One row per course, best attempt first, for every locked grade the student holds.
     *
     * @return array<string, mixed>
     */
    public function transcript(object $student): array
    {
        $rows = $this->bestPerCourse($this->locked($student->student_id));

        return [
            'studentId' => $student->student_id,
            'totalCredits' => (int) $rows->sum('course_sks'),
            'ipk' => $this->gradePointAverage($this->locked($student->student_id)) ?? 0.0,
            'ipkLulus' => $this->gradePointAverage($this->passed($this->locked($student->student_id))) ?? 0.0,
            'items' => $rows->map(fn (object $row) => [
                'courseCode' => $row->course_code,
                'courseName' => $row->course_name,
                // The semester the curriculum places the course in, which is what a
                // transcript prints; the period it was taken in is on the row above.
                'semester' => (int) $row->course_semester,
                'credits' => (int) $row->course_sks,
                'letter' => (string) $row->grade_letter,
                'point' => (float) $row->grade_point,
                'weight' => (float) $row->grade_weight,
                'status' => $row->grade_publish_status,
            ])->all(),
        ];
    }

    /**
     * How far the student is from graduating (FR-T1-013, SRS 5.3).
     *
     * @return array<string, mixed>
     */
    public function progress(object $student): array
    {
        $locked = $this->locked($student->student_id);
        $best = $this->bestPerCourse($locked);
        $passed = $this->passed($best);

        $sksLulus = (int) $passed->sum('course_sks');
        $ipk = $this->gradePointAverage($locked) ?? 0.0;

        return [
            'studentId' => $student->student_id,
            'status' => $student->student_status,
            'sksLulus' => $sksLulus,
            'sksBelumLulus' => max(0, self::GRADUATION_CREDITS - $sksLulus),
            'sksTempuh' => (int) $best->sum('course_sks'),
            'batasLulus' => self::GRADUATION_CREDITS,
            'ipMinimum' => self::MINIMUM_POINT,
            'ipk' => $ipk,
            'ipkLulus' => $this->gradePointAverage($passed) ?? 0.0,
            'percentage' => round($sksLulus / self::GRADUATION_CREDITS * 100, 2),
            'peringatanDo' => $ipk < self::MINIMUM_POINT,
        ];
    }

    /**
     * The running semester of one student: the number, the credits, the two averages, and the
     * advisor slot (FR-T1-013).
     *
     * `advisorLecturerId` answers null because the advisor link lives in `student_periods`,
     * which the ERD keeps and no migration has created yet; M01 already answers the same null
     * on the student record for the same reason.
     *
     * @return array<string, mixed>|null null when no period is running
     */
    public function semesterStatus(object $student): ?array
    {
        $period = DB::table('academic_periods')->where('academic_period_is_active', true)->first();

        if ($period === null) {
            return null;
        }

        $inPeriod = $this->locked($student->student_id, $period->academic_period_id);
        $all = $this->locked($student->student_id);

        return [
            'studentId' => $student->student_id,
            'academicPeriodId' => $period->academic_period_id,
            'semesterNumber' => $this->semesterNumber($student, $period),
            'status' => $student->student_status,
            'sksTaken' => (int) $inPeriod->sum('course_sks'),
            'ips' => $this->gradePointAverage($inPeriod) ?? 0.0,
            'totalCredits' => (int) $all->sum('course_sks'),
            'ipk' => $this->gradePointAverage($all) ?? 0.0,
            'advisorLecturerId' => null,
            'advisorLecturerName' => null,
            'note' => null,
        ];
    }

    /**
     * The courses this student has to repeat, one row per course with the best attempt that
     * did not pass (FR-T1-036).
     *
     * @return list<array<string, mixed>>
     */
    public function retakes(object $student): array
    {
        $rows = $this->bestPerCourse($this->locked($student->student_id));
        $retakes = [];

        foreach ($rows as $row) {
            if (GradeLetter::isPassing($row->grade_letter)) {
                continue;
            }

            $retakes[] = [
                'courseCode' => $row->course_code,
                'courseName' => $row->course_name,
                'credits' => (int) $row->course_sks,
                'semester' => (int) $row->course_semester,
                'letter' => (string) $row->grade_letter,
                'academicPeriodId' => $row->grade_academic_period_id,
                'attempt' => (int) $row->grade_attempt_number,
            ];
        }

        return $retakes;
    }

    /**
     * Which semester of study a period means for this student, read from the entry year.
     */
    private function semesterNumber(object $student, object $period): int
    {
        $year = (int) substr((string) $period->academic_period_id, 4, 4);
        $entry = (int) $student->student_entry_year;
        $number = ($year - $entry) * 2 + 1;

        if ((string) $period->academic_period_type === 'GENAP') {
            $number++;
        }

        return max(1, $number);
    }

    /**
     * The periods of this student that an unanswered questionnaire keeps closed.
     *
     * @return array<string, array{required: int, answered: int}>
     */
    private function closedPeriods(string $studentId): array
    {
        return $this->closed[$studentId] ??= $this->questionnaires->outstandingByPeriod($studentId);
    }

    /**
     * Every locked grade of a student, optionally inside one period.
     *
     * Grades of a closed period are left out of every count below unless the caller asks for
     * them by name (the KHS lists the courses of its own period, with the numbers withheld).
     *
     * @return Collection<int, object>
     */
    private function locked(string $studentId, ?string $periodId = null, bool $respectQuestionnaire = true)
    {
        $query = DB::table('grades')
            ->join('courses', 'courses.course_id', '=', 'grades.grade_course_id')
            ->where('grades.grade_student_id', $studentId)
            ->where('grades.grade_publish_status', GradeService::STATUS_LOCKED)
            ->select('grades.*', 'courses.course_code', 'courses.course_name', 'courses.course_sks', 'courses.course_semester')
            ->orderBy('courses.course_code');

        if ($periodId !== null) {
            $query->where('grades.grade_academic_period_id', $periodId);
        }

        if ($respectQuestionnaire) {
            $closed = $this->closedPeriods($studentId);

            if ($closed !== []) {
                $query->whereNotIn('grades.grade_academic_period_id', array_keys($closed));
            }
        }

        return $query->get();
    }

    /**
     * The best attempt of each course (BR-T1-055): a better point wins, and a tie keeps the
     * later attempt, because that is the one the student finished last.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    private function bestPerCourse($rows)
    {
        return $rows
            ->sortBy([
                ['grade_course_id', 'asc'],
                ['grade_point', 'desc'],
                ['grade_attempt_number', 'desc'],
            ])
            ->unique('grade_course_id')
            ->sortBy('course_code')
            ->values();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    private function passed($rows)
    {
        return $rows->filter(fn (object $row) => GradeLetter::isPassing($row->grade_letter))->values();
    }

    /**
     * Σ weight / Σ SKS, two decimals; null when nothing was taken yet.
     *
     * @param  Collection<int, object>  $rows
     */
    private function gradePointAverage($rows): ?float
    {
        $credits = (int) $rows->sum('course_sks');

        if ($credits === 0) {
            return null;
        }

        return round((float) $rows->sum('grade_weight') / $credits, 2);
    }
}
