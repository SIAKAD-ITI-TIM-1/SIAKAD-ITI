<?php

namespace App\Http\Requests;

use App\Support\GradeLetter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The CoursePrerequisiteInput shape from docs/openapi.yaml (CR-2026-09).
 *
 * Only the body is checked here: whether the target course exists, whether the pair
 * repeats, and whether it would close a loop all depend on stored rows, and those
 * answers are the service's — a 404 or a 422 that names the field, not a `unique`
 * rule that would flatten three different refusals into one message.
 */
class CoursePrerequisiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `role:ADMIN_ACADEMIC`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'requiredCourseId' => ['required', 'string', 'exists:courses,course_id'],
            'minGradeLetter' => ['sometimes', 'nullable', 'string', Rule::in(GradeLetter::values())],
        ];
    }
}
