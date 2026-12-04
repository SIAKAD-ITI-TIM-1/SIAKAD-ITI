<?php

namespace App\Services;

use App\Models\User;
use App\Support\Concerns\NarrowsByScope;
use App\Support\GradeLetter;
use App\Support\GradeScale;
use App\Support\QueryFilter;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Grades: the rows that exist once a student is really enrolled (ERD T19, FR-T1-012).
 *
 * A row is opened when the advisor validates the plan, not while the plan is a draft:
 * until then the student may still drop the class, and a grade for a class nobody took
 * would be a row that has to be cleaned up later. Cancelling the validation takes the
 * untouched rows away again — the ones still in DRAFT with no score written, because a
 * lecturer may already have started filling them.
 *
 * This class holds the row lifecycle and the reading. The arithmetic that turns component
 * scores into a letter, and the publish/lock steps of FR-T1-058, arrive in their own pull
 * requests, so the endpoint added here cannot claim to compute anything yet.
 */
class GradeService
{
    use NarrowsByScope;

    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_PUBLISHED = 'PUBLISHED';

    public const STATUS_LOCKED = 'LOCKED';

    /** A grade a student may see at all: still a draft is not theirs to read yet. */
    private const VISIBLE_TO_STUDENT = [self::STATUS_PUBLISHED, self::STATUS_LOCKED];

    /**
     * Whether a period's questionnaires are all answered belongs to the questionnaire, so the
     * question is asked there instead of joining that table from here (BR-T1-012).
     */
    public function __construct(private readonly QuestionnaireService $questionnaires) {}

    /**
     * Open the DRAFT rows for a plan that has just been validated.
     *
     * @return int how many rows were opened
     */
    public function openFor(object $krs): int
    {
        $items = DB::table('krs_items')
            ->join('classes', 'classes.class_id', '=', 'krs_items.krs_item_class_id')
            ->where('krs_items.krs_item_krs_id', $krs->krs_id)
            ->get(['classes.class_id', 'classes.class_course_id', 'classes.class_academic_period_id']);

        $opened = 0;

        foreach ($items as $item) {
            $exists = DB::table('grades')
                ->where('grade_student_id', $krs->krs_student_id)
                ->where('grade_class_id', $item->class_id)
                ->exists();

            if ($exists) {
                continue;
            }

            // The attempt number counts the times this student has taken this course, so a
            // retake in a later period gets the next number instead of a second row one.
            $attempt = 1 + DB::table('grades')
                ->where('grade_student_id', $krs->krs_student_id)
                ->where('grade_course_id', $item->class_course_id)
                ->count();

            DB::table('grades')->insert([
                'grade_id' => 'grd_'.Str::ulid(),
                'grade_student_id' => $krs->krs_student_id,
                'grade_class_id' => $item->class_id,
                'grade_course_id' => $item->class_course_id,
                'grade_academic_period_id' => $item->class_academic_period_id,
                'grade_attempt_number' => $attempt,
                'grade_publish_status' => self::STATUS_DRAFT,
                'grade_updated_at' => now(),
            ]);

            $opened++;
        }

        return $opened;
    }

    /**
     * Remove the rows a cancelled validation leaves behind, as long as nobody wrote in them.
     *
     * @return int how many rows were removed
     */
    public function withdrawFor(object $krs): int
    {
        $classIds = DB::table('krs_items')
            ->where('krs_item_krs_id', $krs->krs_id)
            ->pluck('krs_item_class_id')
            ->all();

        if ($classIds === []) {
            return 0;
        }

        return DB::table('grades')
            ->where('grade_student_id', $krs->krs_student_id)
            ->whereIn('grade_class_id', $classIds)
            ->where('grade_publish_status', self::STATUS_DRAFT)
            ->whereNull('grade_component_scores')
            ->delete();
    }

    /**
     * The grades the caller may read.
     *
     * A lecturer reads the classes they teach, the academic administrator reads everything,
     * and a student reads their own grades once each one is published — a draft grade is
     * not theirs to see, so the row is left out instead of blurred (FR-T1-058 AC 1).
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function listFor(User $user, array $filters): array
    {
        $student = $this->student($user);
        $lecturerId = $this->lecturerId($user);
        $studentView = false;
        $blocked = [];

        $query = $this->withDetails();

        // How far `grades.view` reaches (CR-2026-10 Paket A): every row, one or more study
        // programmes, or only the caller's own. A programme scope reads the grades of the
        // courses that belong to it — not the whole faculty, and not only their own classes.
        $reach = $this->rowReach($user, 'grades.view');

        if ($reach->reachesAll()) {
            // Nothing to narrow.
        } elseif (! $reach->reachesOwnRowsOnly()) {
            $query->whereIn('courses.course_study_program_id', $reach->studyProgramsOrNothing());
        } elseif ($lecturerId !== null) {
            $query->where('classes.class_lecturer_id', $lecturerId);
        } elseif ($student !== null) {
            $studentView = true;
            // BR-T1-012: a period whose questionnaires are not all answered stays closed for
            // the student behind the row. Read once for the whole list, not per row.
            $blocked = $this->questionnaires->outstandingByPeriod($student->student_id);
            $query->where('grades.grade_student_id', $student->student_id)
                ->whereIn('grades.grade_publish_status', self::VISIBLE_TO_STUDENT);
        } else {
            return [];
        }

        if (($periods = QueryFilter::ids($filters, 'academicPeriodId')) !== null) {
            $query->whereIn('grades.grade_academic_period_id', $periods);
        }

        if (($classes = QueryFilter::ids($filters, 'classId')) !== null) {
            $query->whereIn('grades.grade_class_id', $classes);
        }

        if (($students = QueryFilter::ids($filters, 'studentId')) !== null) {
            // A student naming somebody else would read another person's grades; the only
            // student id they may name is their own, and the scope above already fixed it.
            $query->whereIn('grades.grade_student_id', $studentView ? [$student->student_id] : $students);
        }

        return $query
            ->orderBy('courses.course_code')
            ->orderBy('grades.grade_student_id')
            ->get()
            ->map(fn (object $row) => $this->present(
                $row,
                $studentView,
                isset($blocked[$row->grade_academic_period_id]),
            ))
            ->all();
    }

    /**
     * Write the component scores of one grade; the server does the arithmetic.
     *
     * A lecturer may only write in a class they teach, and the academic administrator may
     * write anywhere. A locked grade refuses every change (409): FR-T1-058 AC 4 says it has
     * to be unlocked first, and that act belongs to the administrator alone.
     *
     * FR-T1-012 AC 4: the client never sends a letter or a point. The final score is either
     * the one the lecturer typed, or the weighted average of the components the class
     * declares in `class_grade_components` — and when the class declares weights but a
     * component is missing, the arithmetic is left open instead of guessing a zero.
     *
     * @param  array<string, mixed>  $input
     * @return array{status: string, grade: ?array<string, mixed>, before: array<string, mixed>, after: array<string, mixed>}
     */
    public function write(User $user, string $gradeId, array $input, ?string $lecturerId): array
    {
        $row = $this->withDetails()
            ->addSelect('classes.class_lecturer_id', 'classes.class_grade_components', 'courses.course_sks', 'courses.course_study_program_id')
            ->where('grades.grade_id', $gradeId)
            ->first();

        if ($row === null) {
            return ['status' => 'missing', 'grade' => null, 'before' => [], 'after' => []];
        }

        if ($row->grade_publish_status === self::STATUS_LOCKED) {
            return ['status' => 'locked', 'grade' => null, 'before' => [], 'after' => []];
        }

        $isAdmin = $this->reachesProgramme($user, 'grades.input', $row->course_study_program_id);

        if (! $isAdmin && $lecturerId !== $row->class_lecturer_id) {
            return ['status' => 'forbidden', 'grade' => null, 'before' => [], 'after' => []];
        }

        $scores = $input['componentScores'];
        $final = $this->finalScore($scores, $input['finalScore'] ?? null, $row->class_grade_components);
        $letter = $final === null ? null : GradeScale::letterFor($final);
        $point = $letter === null ? null : GradeScale::pointFor($letter);
        $weight = $letter === null ? null : GradeScale::weightFor($letter, (int) $row->course_sks);

        $before = $this->arithmetic($row);

        DB::table('grades')->where('grade_id', $gradeId)->update([
            'grade_component_scores' => json_encode($scores),
            'grade_final_score' => $final,
            'grade_letter' => $letter,
            'grade_point' => $point,
            'grade_weight' => $weight,
            'grade_note' => $input['note'] ?? $row->grade_note,
            'grade_updated_by' => $user->user_id,
            'grade_updated_at' => now(),
        ]);

        $fresh = $this->withDetails()
            ->addSelect('classes.class_lecturer_id', 'classes.class_grade_components', 'courses.course_sks')
            ->where('grades.grade_id', $gradeId)
            ->first();

        return [
            'status' => 'written',
            'grade' => $this->present($fresh, false),
            'before' => $before,
            'after' => $this->arithmetic($fresh),
        ];
    }

    /**
     * The courses a student has to repeat: the best locked attempt of a course is a letter
     * that does not pass (FR-T1-036, the `isRetake` filter of CR-2026-08).
     *
     * @return list<string> course ids
     */
    public function failedCourseIds(string $studentId): array
    {
        $best = [];

        $rows = DB::table('grades')
            ->where('grade_student_id', $studentId)
            ->where('grade_publish_status', self::STATUS_LOCKED)
            ->get(['grade_course_id', 'grade_letter', 'grade_point', 'grade_attempt_number']);

        foreach ($rows as $row) {
            $current = $best[$row->grade_course_id] ?? null;

            if ($current === null
                || (float) $row->grade_point > (float) $current->grade_point
                || ((float) $row->grade_point === (float) $current->grade_point
                    && (int) $row->grade_attempt_number > (int) $current->grade_attempt_number)) {
                $best[$row->grade_course_id] = $row;
            }
        }

        $failed = [];

        foreach ($best as $courseId => $row) {
            if (! GradeLetter::isPassing($row->grade_letter)) {
                $failed[] = $courseId;
            }
        }

        return $failed;
    }

    /**
     * Announce the component scores of every grade in a class (FR-T1-058 AC 2).
     *
     * Only a draft becomes published: a row already published or locked is left alone, so
     * pressing the button twice is not an error and does not move a locked grade.
     *
     * @return array{status: string, batch: ?array<string, mixed>}
     */
    public function publishClass(User $user, string $classId, ?string $lecturerId): array
    {
        $class = DB::table('classes')->where('class_id', $classId)->first();

        if ($class === null) {
            return ['status' => 'missing', 'batch' => null];
        }

        if (! $this->mayWriteClass($user, $class, $lecturerId)) {
            return ['status' => 'forbidden', 'batch' => null];
        }

        $affected = DB::table('grades')
            ->where('grade_class_id', $classId)
            ->where('grade_publish_status', self::STATUS_DRAFT)
            ->update([
                'grade_publish_status' => self::STATUS_PUBLISHED,
                'grade_published_at' => now(),
            ]);

        return ['status' => 'published', 'batch' => $this->batch($classId, $affected, self::STATUS_PUBLISHED)];
    }

    /**
     * Lock the announced grades of a class (FR-T1-058 AC 3).
     *
     * A grade that was never announced cannot be locked: only PUBLISHED rows move, so a
     * lecturer who forgot one student sees a smaller `affected` count instead of a lock that
     * hides a grade nobody saw.
     *
     * @return array{status: string, batch: ?array<string, mixed>}
     */
    public function lockClass(User $user, string $classId, ?string $lecturerId): array
    {
        $class = DB::table('classes')->where('class_id', $classId)->first();

        if ($class === null) {
            return ['status' => 'missing', 'batch' => null];
        }

        if (! $this->mayWriteClass($user, $class, $lecturerId)) {
            return ['status' => 'forbidden', 'batch' => null];
        }

        $affected = DB::table('grades')
            ->where('grade_class_id', $classId)
            ->where('grade_publish_status', self::STATUS_PUBLISHED)
            ->update([
                'grade_publish_status' => self::STATUS_LOCKED,
                'grade_locked_at' => now(),
                'grade_locked_by' => $user->user_id,
            ]);

        return ['status' => 'locked', 'batch' => $this->batch($classId, $affected, self::STATUS_LOCKED)];
    }

    /**
     * Take the lock off one grade (FR-T1-058 AC 4).
     *
     * The contract declares no error body for this endpoint beyond 404, so a grade that is
     * not locked is answered as it stands: the caller asked for an unlocked grade and that is
     * what they get. The administrator's act is what the row records.
     *
     * @return array{status: string, grade: ?array<string, mixed>}
     */
    public function unlock(User $user, string $gradeId): array
    {
        $row = DB::table('grades')->where('grade_id', $gradeId)->first();

        if ($row === null) {
            return ['status' => 'missing', 'grade' => null];
        }

        if ($row->grade_publish_status === self::STATUS_LOCKED) {
            DB::table('grades')->where('grade_id', $gradeId)->update([
                'grade_publish_status' => self::STATUS_PUBLISHED,
                'grade_unlocked_at' => now(),
                'grade_updated_by' => $user->user_id,
                'grade_updated_at' => now(),
            ]);
        }

        $fresh = $this->withDetails()
            ->addSelect('classes.class_lecturer_id', 'classes.class_grade_components', 'courses.course_sks')
            ->where('grades.grade_id', $gradeId)
            ->first();

        return ['status' => 'unlocked', 'grade' => $this->present($fresh, false)];
    }

    /**
     * The lecturer of the class, or anybody whose `grades.input` reaches the programme it
     * belongs to.
     */
    private function mayWriteClass(User $user, object $class, ?string $lecturerId): bool
    {
        // The class row does not carry its course, so the programme is read here: a programme
        // scope publishes and locks inside that programme, not inside the whole faculty.
        $programId = DB::table('classes')
            ->join('courses', 'courses.course_id', '=', 'classes.class_course_id')
            ->where('classes.class_id', $class->class_id)
            ->value('courses.course_study_program_id');

        if ($this->reachesProgramme($user, 'grades.input', $programId)) {
            return true;
        }

        return $lecturerId !== null && $lecturerId === $class->class_lecturer_id;
    }

    /**
     * @return array<string, mixed>
     */
    private function batch(string $classId, int $affected, string $status): array
    {
        return [
            'classId' => $classId,
            'affected' => $affected,
            'status' => $status,
            'processedAt' => date(DATE_ATOM),
        ];
    }

    /**
     * The three computed columns of a row, for the audit trail (FR-T1-012 AC 5).
     *
     * @return array{letter: ?string, point: ?float, finalScore: ?float}
     */
    private function arithmetic(object $row): array
    {
        return [
            'letter' => $row->grade_letter,
            'point' => $row->grade_point === null ? null : (float) $row->grade_point,
            'finalScore' => $row->grade_final_score === null ? null : (float) $row->grade_final_score,
        ];
    }

    /**
     * The final score of a row: the one the lecturer typed, or the weighted average of the
     * components the class declares.
     *
     * @param  array<string, int|float>  $scores
     */
    private function finalScore(array $scores, int|float|null $explicit, ?string $components): ?float
    {
        if ($explicit !== null) {
            return round((float) $explicit, 2);
        }

        if ($components === null) {
            return null;
        }

        $weights = json_decode($components, true);

        if (! is_array($weights) || $weights === []) {
            return null;
        }

        $weighted = 0.0;
        $total = 0.0;

        foreach ($weights as $name => $weight) {
            // A missing component means the grade is not finished; answering a number here
            // would weight a zero the lecturer never typed.
            if (! array_key_exists($name, $scores)) {
                return null;
            }

            $weighted += (float) $scores[$name] * (float) $weight;
            $total += (float) $weight;
        }

        return $total == 0.0 ? null : round($weighted / $total, 2);
    }

    /**
     * @return array<string, mixed>
     */
    public function present(object $row, bool $studentView = false, bool $lockedByQuestionnaire = false): array
    {
        $scores = $row->grade_component_scores === null
            ? []
            : (json_decode((string) $row->grade_component_scores, true) ?: []);

        $published = $row->grade_publish_status !== self::STATUS_DRAFT;
        $locked = $row->grade_publish_status === self::STATUS_LOCKED;

        // A closed period keeps the row and hides the numbers: the student is told the course
        // exists and that a questionnaire stands in front of it (BR-T1-012, and BR-06 of the
        // reference system, where the column reads "Isi Kuesioner Dosen" instead of a letter).
        $finalVisible = ($locked || ! $studentView) && ! $lockedByQuestionnaire;

        return [
            'gradeId' => $row->grade_id,
            'studentId' => $row->grade_student_id,
            'classId' => $row->grade_class_id,
            'courseCode' => $row->course_code,
            'attempt' => (int) $row->grade_attempt_number,
            'componentScores' => (object) ($lockedByQuestionnaire || ($studentView && ! $published) ? [] : $scores),
            'finalScore' => $finalVisible && $row->grade_final_score !== null ? (float) $row->grade_final_score : null,
            'letter' => $finalVisible ? (string) ($row->grade_letter ?? '') : '',
            'point' => $finalVisible ? (float) ($row->grade_point ?? 0) : 0.0,
            'weight' => $finalVisible ? (float) ($row->grade_weight ?? 0) : 0.0,
            'status' => $row->grade_publish_status,
            'lockedByQuestionnaire' => $lockedByQuestionnaire,
            'updatedAt' => $row->grade_updated_at === null ? null : date(DATE_ATOM, strtotime((string) $row->grade_updated_at)),
        ];
    }

    /**
     * The student record behind a signed-in account, or null for a staff account.
     */
    private function student(User $user): ?object
    {
        return DB::table('students')->where('student_user_id', $user->user_id)->first();
    }

    /**
     * The lecturer record behind a signed-in account.
     */
    private function lecturerId(User $user): ?string
    {
        return DB::table('lecturers')->where('lecturer_user_id', $user->user_id)->value('lecturer_id');
    }

    private function withDetails(): Builder
    {
        return DB::table('grades')
            ->join('classes', 'classes.class_id', '=', 'grades.grade_class_id')
            ->join('courses', 'courses.course_id', '=', 'grades.grade_course_id')
            ->select('grades.*', 'courses.course_code');
    }
}
