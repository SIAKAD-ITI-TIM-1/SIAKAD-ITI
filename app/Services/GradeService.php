<?php

namespace App\Services;

use App\Models\User;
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
    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_PUBLISHED = 'PUBLISHED';

    public const STATUS_LOCKED = 'LOCKED';

    /** A grade a student may see at all: still a draft is not theirs to read yet. */
    private const VISIBLE_TO_STUDENT = [self::STATUS_PUBLISHED, self::STATUS_LOCKED];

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
        $roles = $user->roles()->pluck('role_name')->all();
        $student = $this->student($user);
        $lecturerId = $this->lecturerId($user);
        $studentView = false;

        $query = $this->withDetails();

        if (in_array('ADMIN_PRODI', $roles, true)) {
            // The academic administrator reads every grade; nothing to narrow.
        } elseif (in_array('LECTURER', $roles, true) && $lecturerId !== null) {
            $query->where('classes.class_lecturer_id', $lecturerId);
        } elseif ($student !== null) {
            $studentView = true;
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
            ->map(fn (object $row) => $this->present($row, $studentView))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(object $row, bool $studentView = false): array
    {
        $scores = $row->grade_component_scores === null
            ? []
            : (json_decode((string) $row->grade_component_scores, true) ?: []);

        $published = $row->grade_publish_status !== self::STATUS_DRAFT;
        $locked = $row->grade_publish_status === self::STATUS_LOCKED;
        $finalVisible = $locked || ! $studentView;

        return [
            'gradeId' => $row->grade_id,
            'studentId' => $row->grade_student_id,
            'classId' => $row->grade_class_id,
            'courseCode' => $row->course_code,
            'attempt' => (int) $row->grade_attempt_number,
            'componentScores' => (object) ($studentView && ! $published ? [] : $scores),
            'finalScore' => $finalVisible && $row->grade_final_score !== null ? (float) $row->grade_final_score : null,
            'letter' => $finalVisible ? (string) ($row->grade_letter ?? '') : '',
            'point' => $finalVisible ? (float) ($row->grade_point ?? 0) : 0.0,
            'weight' => $finalVisible ? (float) ($row->grade_weight ?? 0) : 0.0,
            'status' => $row->grade_publish_status,
            // FR-T1-021 hides the grade until the student fills the questionnaire, which is
            // M05. While that table does not exist there is nothing to be locked by.
            'lockedByQuestionnaire' => false,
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
