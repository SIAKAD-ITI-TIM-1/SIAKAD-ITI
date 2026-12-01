<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The StudentInput shape from docs/openapi.yaml, plus the one optional field the
 * contract does not carry.
 *
 * The contract creates a student record without an email or a password, while the
 * account behind it needs both to be usable. `password` is therefore an optional
 * addition: with it the account is active immediately, without it the account is
 * created inactive with an unknown random secret, because an account nobody can
 * sign into must not look active.
 *
 * `advisorLecturerId` is accepted by the contract but has nowhere to be stored yet
 * — the ERD keeps the advisor on student_periods (M04). Rather than dropping the
 * value silently, the controller answers 422 for it.
 */
class StudentRequest extends FormRequest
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
            'nim' => ['required', 'string', 'max:32'],
            'fullName' => ['required', 'string', 'max:255'],
            'studyProgramId' => ['required', 'string', 'exists:study_programs,study_program_id'],
            'entryYear' => ['required', 'integer', 'min:1900', 'max:2200'],
            'curriculumId' => ['required', 'string', 'exists:curricula,curriculum_id'],
            'advisorLecturerId' => ['sometimes', 'nullable', 'string', 'max:64'],
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:72'],
        ];
    }
}
