<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One course as the contract shapes it. `curriculum_id` comes from the query in
 * CourseService, because a course reaches a curriculum through curriculum_courses.
 */
class CourseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'courseId' => $this->course_id,
            'code' => $this->course_code,
            'name' => $this->course_name,
            'credits' => (int) $this->course_sks,
            'semester' => (int) $this->course_semester,
            'type' => $this->course_type,
            'curriculumId' => $this->curriculum_id,
            'studyProgramId' => $this->course_study_program_id,
            'replacesCourseId' => $this->course_replaces_course_id,
        ];
    }
}
