<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The StudentUpdate shape from docs/openapi.yaml. The NIM is not part of it: an
 * identifier that other records already point at is not renamed by an edit.
 *
 * `status` speaks the contract vocabulary and is translated to the database code by
 * the service. `advisorLecturerId` is accepted by the contract but has nowhere to be
 * stored yet (the ERD keeps the advisor on student_periods, M04), so the controller
 * refuses it rather than dropping it silently.
 */
class StudentUpdateRequest extends FormRequest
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
            'fullName' => ['required', 'string', 'max:255'],
            'studyProgramId' => ['required', 'string', 'exists:study_programs,study_program_id'],
            'entryYear' => ['required', 'integer', 'min:1900', 'max:2200'],
            'curriculumId' => ['required', 'string', 'exists:curricula,curriculum_id'],
            'advisorLecturerId' => ['sometimes', 'nullable', 'string', 'max:64'],
            'status' => ['required', 'string', 'in:ACTIVE,CUTI,NON_ACTIVE,KAMPUS_MERDEKA,LULUS'],
        ];
    }
}
