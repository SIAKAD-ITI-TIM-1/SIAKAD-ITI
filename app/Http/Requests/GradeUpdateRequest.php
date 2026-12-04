<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The GradeInput shape from docs/openapi.yaml, minus the arithmetic.
 *
 * The client sends the component scores and, optionally, a final score of its own. It never
 * sends a letter, a point, or a weight: FR-T1-012 AC 4 has the server compute those.
 */
class GradeUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `role:LECTURER,ADMIN_PRODI`; whose class it is is checked in the
        // controller, because only the row knows its lecturer.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'componentScores' => ['required', 'array', 'min:1'],
            'componentScores.*' => ['numeric', 'between:0,100'],
            'finalScore' => ['sometimes', 'nullable', 'numeric', 'between:0,100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
