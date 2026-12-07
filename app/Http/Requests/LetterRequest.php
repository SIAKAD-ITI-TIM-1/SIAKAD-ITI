<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The LetterInput shape from docs/openapi.yaml.
 *
 * FR-T1-031 AC 2 keeps the type from the list rather than free text, so the id is checked
 * against `letter_types`. AC 1 refuses a supporting file that is not a PDF: the contract
 * carries the file as a path, not as an upload, so the rule is the extension.
 */
class LetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `can:letters.request`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'letterTypeId' => ['required', 'string', 'exists:letter_types,letter_type_id'],
            'academicPeriodId' => ['required', 'string', 'exists:academic_periods,academic_period_id'],
            'note' => ['required', 'string', 'max:500'],
            'filePath' => ['required', 'string', 'max:255', 'regex:/\.pdf$/i'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'filePath.regex' => 'Berkas pendukung harus berupa PDF.',
        ];
    }
}
