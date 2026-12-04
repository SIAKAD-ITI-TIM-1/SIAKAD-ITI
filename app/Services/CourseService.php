<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CourseService
{
    /**
     * Page through the catalogue, joined to the curriculum that offers each course.
     *
     * Each filter arrives as a list because contract §6.17 lets one filter carry
     * several values (`?semester=3,5`); the controller has already split and checked
     * them, so a single value is simply a list of one.
     *
     * @param  array{curriculumId?: list<string>|null, studyProgramId?: list<string>|null, semester?: list<int>|null, search?: string|null}  $filters
     * @param  list<string>|null  $reachedPrograms  the programmes the caller's `courses.view` reaches, or null for the whole catalogue
     */
    public function paginate(array $filters, int $page, int $limit, ?array $reachedPrograms = null): LengthAwarePaginator
    {
        $query = $this->catalogue();

        if ($reachedPrograms !== null) {
            $query->whereIn('courses.course_study_program_id', $reachedPrograms);
        }

        if (isset($filters['curriculumId'])) {
            $query->whereIn('curriculum_courses.curriculum_course_curriculum_id', $filters['curriculumId']);
        }

        if (isset($filters['studyProgramId'])) {
            $query->whereIn('courses.course_study_program_id', $filters['studyProgramId']);
        }

        if (isset($filters['semester'])) {
            $query->whereIn('courses.course_semester', $filters['semester']);
        }

        if (isset($filters['search'])) {
            $needle = '%'.$filters['search'].'%';

            $query->where(function (Builder $inner) use ($needle) {
                $inner->where('courses.course_code', 'ilike', $needle)
                    ->orWhere('courses.course_name', 'ilike', $needle);
            });
        }

        return $query->orderBy('courses.course_code')->paginate(perPage: $limit, page: $page);
    }

    /**
     * One course with the curriculum that offers it, or null when it does not exist.
     */
    public function find(string $courseId): ?object
    {
        return $this->catalogue()->where('courses.course_id', $courseId)->first();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{created: bool, course: object|null}
     */
    public function create(array $input): array
    {
        if ($this->codeExists($input['code'])) {
            return ['created' => false, 'course' => null];
        }

        $studyProgramId = DB::table('curricula')
            ->where('curriculum_id', $input['curriculumId'])
            ->value('curriculum_study_program_id');

        $courseId = 'crs_'.Str::ulid();

        try {
            DB::transaction(function () use ($input, $studyProgramId, $courseId) {
                DB::table('courses')->insert([
                    'course_id' => $courseId,
                    'course_study_program_id' => $studyProgramId,
                    'course_code' => $input['code'],
                    'course_name' => $input['name'],
                    'course_sks' => $input['credits'],
                    'course_semester' => $input['semester'],
                    'course_type' => $input['type'],
                    'course_replaces_course_id' => $input['replacesCourseId'] ?? null,
                ]);

                DB::table('curriculum_courses')->insert([
                    'curriculum_course_id' => 'cuc_'.Str::ulid(),
                    'curriculum_course_curriculum_id' => $input['curriculumId'],
                    'curriculum_course_course_id' => $courseId,
                    'curriculum_course_semester' => $input['semester'],
                ]);
            });
        } catch (QueryException $e) {
            // A concurrent request won the unique index; treat it the same way.
            if ($this->isDuplicate($e)) {
                return ['created' => false, 'course' => null];
            }

            throw $e;
        }

        return ['created' => true, 'course' => $this->find($courseId)];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{found: bool, duplicate: bool, course: object|null}
     */
    public function update(string $courseId, array $input): array
    {
        $existing = DB::table('courses')->where('course_id', $courseId)->first();

        if ($existing === null) {
            return ['found' => false, 'duplicate' => false, 'course' => null];
        }

        if ($this->codeExists($input['code'], $courseId)) {
            return ['found' => true, 'duplicate' => true, 'course' => null];
        }

        $studyProgramId = DB::table('curricula')
            ->where('curriculum_id', $input['curriculumId'])
            ->value('curriculum_study_program_id');

        try {
            DB::transaction(function () use ($courseId, $input, $studyProgramId) {
                DB::table('courses')->where('course_id', $courseId)->update([
                    'course_study_program_id' => $studyProgramId,
                    'course_code' => $input['code'],
                    'course_name' => $input['name'],
                    'course_sks' => $input['credits'],
                    'course_semester' => $input['semester'],
                    'course_type' => $input['type'],
                    'course_replaces_course_id' => $input['replacesCourseId'] ?? null,
                ]);

                // The placement follows the course: one curriculum per course in this
                // release, and the semester the curriculum offers it in is the same one.
                DB::table('curriculum_courses')
                    ->where('curriculum_course_course_id', $courseId)
                    ->update([
                        'curriculum_course_curriculum_id' => $input['curriculumId'],
                        'curriculum_course_semester' => $input['semester'],
                    ]);
            });
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return ['found' => true, 'duplicate' => true, 'course' => null];
            }

            throw $e;
        }

        return ['found' => true, 'duplicate' => false, 'course' => $this->find($courseId)];
    }

    /**
     * Delete a course together with its curriculum placements.
     *
     * A course a class already uses is refused: the class would lose the course it
     * teaches, and the ERD keeps that reference strict.
     *
     * @return string one of 'deleted', 'missing', 'in_use'
     */
    public function delete(string $courseId): string
    {
        if (! DB::table('courses')->where('course_id', $courseId)->exists()) {
            return 'missing';
        }

        if (DB::table('classes')->where('class_course_id', $courseId)->exists()) {
            return 'in_use';
        }

        DB::transaction(function () use ($courseId) {
            DB::table('curriculum_courses')->where('curriculum_course_course_id', $courseId)->delete();
            DB::table('courses')->where('course_id', $courseId)->delete();
        });

        return 'deleted';
    }

    private function catalogue(): Builder
    {
        return Course::query()
            ->join('curriculum_courses', 'curriculum_course_course_id', '=', 'course_id')
            ->select('courses.*', 'curriculum_courses.curriculum_course_curriculum_id as curriculum_id');
    }

    private function codeExists(string $code, ?string $exceptCourseId = null): bool
    {
        return DB::table('courses')
            ->where('course_code', $code)
            ->when($exceptCourseId !== null, fn ($query) => $query->where('course_id', '!=', $exceptCourseId))
            ->exists();
    }

    private function isDuplicate(QueryException $e): bool
    {
        return str_contains($e->getMessage(), 'courses_course_code_unique');
    }
}
