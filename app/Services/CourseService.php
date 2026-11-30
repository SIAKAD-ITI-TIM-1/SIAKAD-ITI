<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class CourseService
{
    /**
     * Page through the catalogue, joined to the curriculum that offers each course.
     *
     * @param  array{curriculumId?: string, studyProgramId?: string, semester?: int, search?: string}  $filters
     */
    public function paginate(array $filters, int $page, int $limit): LengthAwarePaginator
    {
        $query = Course::query()
            ->join('curriculum_courses', 'curriculum_course_course_id', '=', 'course_id')
            ->select('courses.*', 'curriculum_courses.curriculum_course_curriculum_id as curriculum_id');

        if (isset($filters['curriculumId'])) {
            $query->where('curriculum_courses.curriculum_course_curriculum_id', $filters['curriculumId']);
        }

        if (isset($filters['studyProgramId'])) {
            $query->where('courses.course_study_program_id', $filters['studyProgramId']);
        }

        if (isset($filters['semester'])) {
            $query->where('courses.course_semester', $filters['semester']);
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
}
