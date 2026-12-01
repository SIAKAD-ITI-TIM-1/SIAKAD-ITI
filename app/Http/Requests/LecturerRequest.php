<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The LecturerInput shape from docs/openapi.yaml, plus the optional password the
 * contract does not carry.
 *
 * `lecturers.lecturer_user_id` is not nullable, so a lecturer always has an account.
 * With `password` it starts active; without it the account is created inactive with
 * an unknown secret, the same rule as a student.
 *
 * The status filter is written as "aktif atau non_aktif" in the contract table while
 * the database stores AKTIF and NON_AKTIF, so both spellings are accepted and the
 * service uppercases them.
 */
class LecturerRequest extends FormRequest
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
            'nidn' => ['required', 'string', 'max:32'],
            'fullName' => ['required', 'string', 'max:255'],
            'unitId' => ['required', 'string', 'exists:units,unit_id'],
            'status' => ['required', 'string', 'in:AKTIF,NON_AKTIF,aktif,non_aktif'],
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:72'],
        ];
    }
}
