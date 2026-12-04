<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The SupportingActivityInput shape from docs/openapi.yaml.
 *
 * The two department fields are free text, not keys: the reference form asks for the
 * department name in Indonesian and in English (`departemen`, `departemenen`), and there
 * is no table of departments to point at. `unitId` is the campus unit the activity is
 * filed under, which is why it is checked against `units` and not against the text.
 */
class SupportingActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `role:STUDENT,ADMIN_PRODI`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'unitId' => ['required', 'string', 'exists:units,unit_id'],
            'academicPeriodId' => ['required', 'string', 'exists:academic_periods,academic_period_id'],
            'typeId' => ['required', 'string', 'exists:supporting_types,supporting_type_id'],
            'departmentId' => ['required', 'string', 'max:191'],
            'departmentEn' => ['required', 'string', 'max:191'],
            'group' => ['nullable', 'string', 'max:64'],
            'companyName' => ['nullable', 'string', 'max:191'],
            'companyAddress' => ['nullable', 'string', 'max:500'],
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            'decreeNumber' => ['required', 'string', 'max:64'],
            'decreeDate' => ['required', 'date'],
        ];
    }
}
