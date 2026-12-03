<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One prerequisite row as the contract shapes it. The code and name belong to the
 * course that has to be passed, because the caller already knows the course it asked
 * about — the target's own id is in the path.
 */
class CoursePrerequisiteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'coursePrerequisiteId' => $this->course_prerequisite_id,
            'requiredCourseId' => $this->course_prerequisite_required_course_id,
            'requiredCourseCode' => $this->required_course_code,
            'requiredCourseName' => $this->required_course_name,
            'minGradeLetter' => $this->course_prerequisite_min_grade_letter,
        ];
    }
}
