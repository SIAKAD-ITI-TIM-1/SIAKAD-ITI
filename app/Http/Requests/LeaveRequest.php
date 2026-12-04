<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The LeaveInput shape from docs/openapi.yaml.
 *
 * The reason is free text the approvers read, so it must be long enough to say
 * something: an empty sentence would leave three people approving nothing.
 */
class LeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `role:STUDENT`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'academicPeriodId' => ['required', 'string', 'exists:academic_periods,academic_period_id'],
            'startSemester' => ['required', 'integer', 'between:1,14'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }
}
