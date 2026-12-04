<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The AttendanceInput shape from docs/openapi.yaml: a status and an optional note.
 *
 * The four statuses are the contract's enum, so a fifth value is a 422 naming `status` rather than
 * reaching the database's check constraint.
 */
class AttendanceUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `can:attendances.record`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:HADIR,SAKIT,IZIN,ALPA'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
