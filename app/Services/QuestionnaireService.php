<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The lecturer questionnaire behind FR-T1-026 (ERD T20).
 *
 * A student answers 15 scale items about each lecturer of each course they took, plus one free
 * comment. The contract has no endpoint that creates a questionnaire, so the rows are opened here:
 * reading the list opens the PENDING ones for every class on the caller's plans, the same way
 * reading a KRS opens its draft. The unique key is what makes that safe to repeat — a second read
 * finds the row already there.
 *
 * The contract says this endpoint answers **only the caller's own data**, so an account without a
 * student record (an administrator, a lecturer) gets an empty page rather than a refusal: the code
 * they hold is what lets them in, and there is nothing of theirs to show.
 */
class QuestionnaireService
{
    public const STATUS_PENDING = 'PENDING';

    public const STATUS_SUBMITTED = 'SUBMITTED';

    /** Fifteen scale items, each worth 1–4; the sixteenth item is the free comment. */
    public const ITEMS = 15;

    public const MIN_SCORE = 1;

    public const MAX_SCORE = 4;

    /**
     * The questionnaires the caller may read, with the PENDING ones opened first.
     */
    public function listFor(User $user, int $page, int $limit): LengthAwarePaginator
    {
        $student = $this->student($user);

        if ($student === null) {
            return new LengthAwarePaginator([], 0, $limit, $page);
        }

        $this->openPending($student);

        return $this->rows()
            ->where('questionnaires.questionnaire_student_id', $student->student_id)
            ->orderByDesc('academic_periods.academic_period_start')
            ->orderBy('courses.course_code')
            ->paginate(perPage: $limit, page: $page);
    }

    /**
     * Store the answers of one questionnaire and mark it filled.
     *
     * @param  list<array{item: int, score: int}>  $answers
     * @return array{status: string, row: object|null} one of 'stored', 'missing', 'already_submitted', 'incomplete'
     */
    public function submit(object $student, string $questionnaireId, array $answers): array
    {
        $row = DB::table('questionnaires')
            ->where('questionnaire_id', $questionnaireId)
            ->where('questionnaire_student_id', $student->student_id)
            ->first();

        if ($row === null) {
            return ['status' => 'missing', 'row' => null];
        }

        if ($row->questionnaire_status === self::STATUS_SUBMITTED) {
            return ['status' => 'already_submitted', 'row' => null];
        }

        $complete = $this->complete($answers);

        if ($complete === null) {
            return ['status' => 'incomplete', 'row' => null];
        }

        $score = array_sum(array_column($complete, 'score')) / self::ITEMS;

        DB::table('questionnaires')->where('questionnaire_id', $questionnaireId)->update([
            'questionnaire_status' => self::STATUS_SUBMITTED,
            'questionnaire_answers' => json_encode($complete),
            'questionnaire_score' => round($score, 2),
            'questionnaire_submitted_at' => now(),
            'questionnaire_updated_at' => now(),
        ]);

        return ['status' => 'stored', 'row' => $this->find($questionnaireId)];
    }

    public function find(string $questionnaireId): ?object
    {
        return $this->rows()->where('questionnaires.questionnaire_id', $questionnaireId)->first();
    }

    /**
     * The student record behind a signed-in account, or null for a staff account.
     */
    public function student(User $user): ?object
    {
        return DB::table('students')->where('student_user_id', $user->user_id)->first();
    }

    /**
     * The periods where this student still owes an answer, with how many.
     *
     * The set that has to be answered is read from the plans, not from `questionnaires`: rows
     * are only opened when the list is read (see openPending), so a student who never opened
     * it would otherwise look finished and the gate would open on nothing.
     *
     * Only a class with a lecturer counts, and only once per lecturer and course, which is
     * exactly the pair `openPending` writes and the unique key below guards.
     *
     * @return array<string, array{required: int, answered: int}> keyed by period id, closed ones only
     */
    public function outstandingByPeriod(string $studentId): array
    {
        $required = [];

        $classes = DB::table('krs_items')
            ->join('krs', 'krs_id', '=', 'krs_item_krs_id')
            ->join('classes', 'class_id', '=', 'krs_item_class_id')
            ->where('krs_student_id', $studentId)
            ->whereNotNull('class_lecturer_id')
            ->get(['class_lecturer_id', 'class_course_id', 'class_academic_period_id']);

        foreach ($classes as $class) {
            $required[$class->class_academic_period_id][$class->class_lecturer_id.'|'.$class->class_course_id] = true;
        }

        if ($required === []) {
            return [];
        }

        $answered = [];

        $rows = DB::table('questionnaires')
            ->where('questionnaire_student_id', $studentId)
            ->where('questionnaire_status', self::STATUS_SUBMITTED)
            ->get(['questionnaire_lecturer_id', 'questionnaire_course_id', 'questionnaire_academic_period_id']);

        foreach ($rows as $row) {
            $answered[$row->questionnaire_academic_period_id][$row->questionnaire_lecturer_id.'|'.$row->questionnaire_course_id] = true;
        }

        $outstanding = [];

        foreach ($required as $periodId => $pairs) {
            $missing = array_diff_key($pairs, $answered[$periodId] ?? []);

            if ($missing !== []) {
                $outstanding[(string) $periodId] = [
                    'required' => count($pairs),
                    'answered' => count($pairs) - count($missing),
                ];
            }
        }

        return $outstanding;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'questionnaireId' => $row->questionnaire_id,
            'studentId' => $row->questionnaire_student_id,
            'lecturerId' => $row->questionnaire_lecturer_id,
            'lecturerName' => $row->lecturer_full_name,
            'courseCode' => $row->course_code,
            'courseName' => $row->course_name,
            'academicPeriodId' => $row->questionnaire_academic_period_id,
            'status' => $row->questionnaire_status,
            // The contract types the score as an integer while the SRS states the scale as
            // 1.00–4.00: the column keeps the two decimals, the answer carries the whole number.
            'score' => $row->questionnaire_score === null ? null : (int) round((float) $row->questionnaire_score),
            'submittedAt' => $row->questionnaire_submitted_at === null
                ? null
                : date(DATE_ATOM, strtotime($row->questionnaire_submitted_at)),
        ];
    }

    /**
     * Open one PENDING questionnaire per (lecturer, course, period) on the student's plans.
     *
     * `insertOrIgnore` is what keeps the repeat harmless: the unique key refuses a second row and
     * nothing is reported, because a questionnaire that already exists is the state being asked
     * for. Nothing is opened for a plan item whose class has no lecturer — the questionnaire is
     * about a person, and there would be nobody to name.
     */
    private function openPending(object $student): void
    {
        $classes = DB::table('krs_items')
            ->join('krs', 'krs_id', '=', 'krs_item_krs_id')
            ->join('classes', 'class_id', '=', 'krs_item_class_id')
            ->where('krs_student_id', $student->student_id)
            ->get([
                'classes.class_id',
                'classes.class_course_id',
                'classes.class_lecturer_id',
                'classes.class_academic_period_id',
            ]);

        $now = now();

        foreach ($classes as $class) {
            DB::table('questionnaires')->insertOrIgnore([
                'questionnaire_id' => 'qst_'.Str::ulid(),
                'questionnaire_student_id' => $student->student_id,
                'questionnaire_lecturer_id' => $class->class_lecturer_id,
                'questionnaire_course_id' => $class->class_course_id,
                'questionnaire_class_id' => $class->class_id,
                'questionnaire_academic_period_id' => $class->class_academic_period_id,
                'questionnaire_status' => self::STATUS_PENDING,
                'questionnaire_created_at' => $now,
                'questionnaire_updated_at' => $now,
            ]);
        }
    }

    /**
     * The fifteen items, each answered once inside the scale, or null when something is missing.
     *
     * The contract's `answers` array carries no ordering guarantee and no client-side proof that
     * every item is present, so completeness is decided here rather than trusted.
     *
     * @param  list<mixed>  $answers
     * @return list<array{item: int, score: int}>|null
     */
    private function complete(array $answers): ?array
    {
        $byItem = [];

        foreach ($answers as $answer) {
            if (! is_array($answer) || ! isset($answer['item'], $answer['score'])) {
                return null;
            }

            $item = (int) $answer['item'];
            $score = (int) $answer['score'];

            if ($item < 1 || $item > self::ITEMS || $score < self::MIN_SCORE || $score > self::MAX_SCORE) {
                return null;
            }

            // A second answer for one item is a contradiction, not a later opinion.
            if (isset($byItem[$item])) {
                return null;
            }

            $byItem[$item] = $score;
        }

        if (count($byItem) !== self::ITEMS) {
            return null;
        }

        ksort($byItem);

        $complete = [];

        foreach ($byItem as $item => $score) {
            $complete[] = ['item' => $item, 'score' => $score];
        }

        return $complete;
    }

    private function rows(): Builder
    {
        return DB::table('questionnaires')
            ->join('lecturers', 'lecturer_id', '=', 'questionnaire_lecturer_id')
            ->join('courses', 'course_id', '=', 'questionnaire_course_id')
            ->join('academic_periods', 'academic_period_id', '=', 'questionnaire_academic_period_id')
            ->select(
                'questionnaires.*',
                'lecturers.lecturer_full_name',
                'courses.course_code',
                'courses.course_name',
                'academic_periods.academic_period_start',
            );
    }
}
