<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The AcademicPeriodUpdate shape from docs/openapi.yaml: every field is required,
 * because the screen writes the whole row.
 */
class AcademicPeriodRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:GANJIL,GENAP,PENDEK,ANTARA'],
            'isActive' => ['required', 'boolean'],
            'isKrsPhase' => ['required', 'boolean'],
            'krsRegularDeadline' => ['required', 'date'],
            'krsMbkmDeadline' => ['required', 'date'],
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
        ];
    }
}
