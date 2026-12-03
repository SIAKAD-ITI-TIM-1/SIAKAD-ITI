<?php

namespace App\Services;

use App\Models\CoursePrerequisite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The prerequisite pairs of one course (T49, CR-2026-09).
 *
 * The four refusals are decided here, not in the controller, so M03 can reuse the
 * same rules later: a course cannot require itself, a pair cannot repeat, a pair that
 * closes a one-step cycle is refused, and a required course must exist. Only the last
 * one is a body validation — the other three depend on rows already stored, which is
 * exactly what a `exists` rule cannot see.
 */
class CoursePrerequisiteService
{
    /**
     * Every prerequisite of one course, with the code and name the caller needs to
     * show, or null when the course itself does not exist.
     *
     * @return list<object>|null
     */
    public function listForCourse(string $courseId): ?array
    {
        if (! $this->courseExists($courseId)) {
            return null;
        }

        return CoursePrerequisite::query()
            ->join('courses as required', 'required.course_id', '=', 'course_prerequisites.course_prerequisite_required_course_id')
            ->where('course_prerequisites.course_prerequisite_course_id', $courseId)
            ->orderBy('required.course_code')
            ->get($this->select())
            ->all();
    }

    /**
     * @param  array{requiredCourseId: string, minGradeLetter?: string|null}  $input
     * @return array{status: string, row: object|null}
     */
    public function create(string $courseId, array $input): array
    {
        $requiredCourseId = $input['requiredCourseId'];
        $letter = $input['minGradeLetter'] ?? 'D';

        if (! $this->courseExists($courseId)) {
            return ['status' => 'missing_course', 'row' => null];
        }

        if ($requiredCourseId === $courseId) {
            return ['status' => 'self', 'row' => null];
        }

        if ($this->pairExists($courseId, $requiredCourseId)) {
            return ['status' => 'duplicate', 'row' => null];
        }

        // One step is enough to close a loop: if the required course already names this
        // course as its own prerequisite, the catalogue would never let a student start.
        if ($this->pairExists($requiredCourseId, $courseId)) {
            return ['status' => 'cycle', 'row' => null];
        }

        $prerequisiteId = 'cpr_'.Str::ulid();
        $now = now();

        DB::table('course_prerequisites')->insert([
            'course_prerequisite_id' => $prerequisiteId,
            'course_prerequisite_course_id' => $courseId,
            'course_prerequisite_required_course_id' => $requiredCourseId,
            'course_prerequisite_min_grade_letter' => $letter,
            'course_prerequisite_created_at' => $now,
            'course_prerequisite_updated_at' => $now,
        ]);

        return ['status' => 'created', 'row' => $this->row($prerequisiteId)];
    }

    /**
     * Delete one pair, but only the pair that belongs to the course in the path: an id
     * from another course is a 404, not a silent delete.
     */
    public function delete(string $courseId, string $prerequisiteId): bool
    {
        return DB::table('course_prerequisites')
            ->where('course_prerequisite_id', $prerequisiteId)
            ->where('course_prerequisite_course_id', $courseId)
            ->delete() === 1;
    }

    private function courseExists(string $courseId): bool
    {
        return DB::table('courses')->where('course_id', $courseId)->exists();
    }

    private function pairExists(string $courseId, string $requiredCourseId): bool
    {
        return CoursePrerequisite::query()
            ->where('course_prerequisite_course_id', $courseId)
            ->where('course_prerequisite_required_course_id', $requiredCourseId)
            ->exists();
    }

    private function row(string $prerequisiteId): ?object
    {
        return CoursePrerequisite::query()
            ->join('courses as required', 'required.course_id', '=', 'course_prerequisites.course_prerequisite_required_course_id')
            ->where('course_prerequisites.course_prerequisite_id', $prerequisiteId)
            ->first($this->select());
    }

    /**
     * The columns both queries hand to the resource; the joined aliases are the ones
     * `CoursePrerequisiteResource` reads.
     *
     * @return list<string>
     */
    private function select(): array
    {
        return [
            'course_prerequisites.course_prerequisite_id',
            'course_prerequisites.course_prerequisite_required_course_id',
            'course_prerequisites.course_prerequisite_min_grade_letter',
            'required.course_code as required_course_code',
            'required.course_name as required_course_name',
        ];
    }
}
