<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The ClassInput shape from docs/openapi.yaml. The day names are the contract
 * enum; the times are HH:MM and must move forward.
 */
class ClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `role:ADMIN_PRODI`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'courseId' => ['required', 'string', 'exists:courses,course_id'],
            'name' => ['required', 'string', 'max:64'],
            'lecturerId' => ['required', 'string', 'exists:lecturers,lecturer_id'],
            'academicPeriodId' => ['required', 'string', 'exists:academic_periods,academic_period_id'],
            'day' => ['required', 'string', 'in:SENIN,SELASA,RABU,KAMIS,JUMAT,SABTU'],
            'startTime' => ['required', 'date_format:H:i'],
            'endTime' => ['required', 'date_format:H:i', 'after:startTime'],
            'room' => ['required', 'string', 'max:64'],
            // CR-2026-08.4: the column exists now, so a class can be opened as regular,
            // employee, or MBKM. Omitted means REGULER, the column default.
            'classSystem' => ['sometimes', 'string', 'in:REGULER,KARYAWAN,MBKM'],
            // CR-2026-10 Paket B: capacity is optional; omitted or null means the class
            // accepts students without a limit until an administrator fills the number.
            'classQuota' => ['sometimes', 'nullable', 'integer', 'min:1'],
            // CR-2026-12. The half BR-030 reads for the NRP parity rule; omitted or null
            // means the class is open to both halves.
            'classParallelCode' => ['sometimes', 'nullable', 'string', 'in:A,B'],
        ];
    }
}
