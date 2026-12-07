<?php

namespace App\Http\Requests;

use App\Services\LetterService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The LetterValidation shape from docs/openapi.yaml.
 *
 * The contract types `level` and `decision` as plain strings. The vocabulary this module
 * uses is the one the two validation columns of the ERD already name — LECTURER, DEAN — and
 * the decision words the leave endpoint already uses — APPROVED, REJECTED. A rejection has
 * to carry a note, because FR-T1-032 AC 2 says a refusal fills the admin note.
 */
class LetterValidationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `can:letters.validate`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'level' => ['required', 'string', Rule::in(LetterService::LEVELS)],
            'decision' => ['required', 'string', Rule::in(LetterService::DECISIONS)],
            'note' => ['nullable', 'string', 'max:500', 'required_if:decision,'.LetterService::DECISION_REJECTED],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.required_if' => 'Penolakan wajib menyertakan catatan admin.',
        ];
    }
}
