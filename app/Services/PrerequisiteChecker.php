<?php

namespace App\Services;

use App\Support\GradeLetter;
use Illuminate\Support\Facades\DB;

/**
 * BR-034: a course may only be taken once the courses it requires are passed (issue #166).
 *
 * The rules are the rows `course_prerequisites` holds — the table CR-2026-09 added for exactly
 * this — and the result it compares against comes from GradeReader, because a grade is M04's
 * data and this module has no business reading the table itself.
 *
 * A course with no prerequisite row is free to take. A required course with no locked result
 * fails the rule: "not taken yet" is not a pass, and answering the other way would let a
 * student skip the whole chain.
 */
class PrerequisiteChecker
{
    public function __construct(private readonly GradeReader $grades) {}

    /**
     * The first requirement the student does not meet, or null when every one is met.
     *
     * @return array{courseCode: string, minGradeLetter: string}|null
     */
    public function unmet(string $studentId, string $courseId): ?array
    {
        $required = DB::table('course_prerequisites')
            ->join('courses', 'courses.course_id', '=', 'course_prerequisites.course_prerequisite_required_course_id')
            ->where('course_prerequisites.course_prerequisite_course_id', $courseId)
            ->orderBy('courses.course_code')
            ->get([
                'courses.course_id',
                'courses.course_code',
                'course_prerequisites.course_prerequisite_min_grade_letter',
            ]);

        foreach ($required as $row) {
            $earned = $this->grades->bestLetter($studentId, $row->course_id);

            if (! GradeLetter::meets($earned ?? 'E', $row->course_prerequisite_min_grade_letter)) {
                return [
                    'courseCode' => $row->course_code,
                    'minGradeLetter' => $row->course_prerequisite_min_grade_letter,
                ];
            }
        }

        return null;
    }
}
