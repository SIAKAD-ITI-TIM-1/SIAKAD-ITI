<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * The one question another module asks about grades: what letter did this student earn for
 * this course (issue #166, BR-034)?
 *
 * Only a locked grade answers, because nothing else counts as a result yet (FR-T1-058 AC 3),
 * and the best attempt wins so a student who repeated a course is judged on the pass and not
 * on the failure before it (BR-T1-055).
 */
class GradeReader
{
    /**
     * The best locked letter of one course, or null when the student has no result for it.
     */
    public function bestLetter(string $studentId, string $courseId): ?string
    {
        $row = DB::table('grades')
            ->where('grade_student_id', $studentId)
            ->where('grade_course_id', $courseId)
            ->where('grade_publish_status', GradeService::STATUS_LOCKED)
            ->orderByDesc('grade_point')
            ->orderByDesc('grade_attempt_number')
            ->first(['grade_letter']);

        return $row?->grade_letter;
    }
}
