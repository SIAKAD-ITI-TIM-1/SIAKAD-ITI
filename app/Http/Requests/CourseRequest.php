<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The CourseInput shape from docs/openapi.yaml. A duplicate code is not a
 * validation error: the contract gives it 409 DUPLICATE_RESOURCE, so the service
 * answers that instead of a `unique` rule.
 */
class CourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `role:ADMIN_ACADEMIC`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'credits' => ['required', 'integer', 'between:1,6'],
            'semester' => ['required', 'integer', 'between:1,14'],
            'type' => ['required', 'string', 'in:WAJIB,PILIHAN'],
            'curriculumId' => ['required', 'string', 'exists:curricula,curriculum_id'],
            'replacesCourseId' => ['sometimes', 'nullable', 'string', 'exists:courses,course_id'],
        ];
    }
}
