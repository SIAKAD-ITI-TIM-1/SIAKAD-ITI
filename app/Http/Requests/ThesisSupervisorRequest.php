<?php

namespace App\Http\Requests;

use App\Support\ThesisSupervisorRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The ThesisSupervisorInput shape from docs/openapi.yaml (CR-2026-10 Paket D).
 *
 * Only the body is checked here. Whether the lecturer already holds that role on the thesis
 * is a question about stored rows, and the service answers it with a 422 that names `role`.
 */
class ThesisSupervisorRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `can:thesis_supervisors.manage`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'lecturerId' => ['required', 'string', 'exists:lecturers,lecturer_id'],
            'role' => ['required', 'string', Rule::in(ThesisSupervisorRole::values())],
        ];
    }
}
