<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The QuestionnaireSubmit shape from docs/openapi.yaml.
 *
 * The contract sends the answers as a list of `{item, score}`. Laravel can check the shape of
 * each entry and how many arrived, but not that the fifteen items are each answered exactly once
 * — that is decided in `QuestionnaireService`, which is the place that also knows the scale.
 */
class QuestionnaireSubmitRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `can:questionnaires.submit`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'answers' => ['required', 'array', 'size:15'],
            'answers.*.item' => ['required', 'integer', 'between:1,15'],
            'answers.*.score' => ['required', 'integer', 'between:1,4'],
        ];
    }
}
