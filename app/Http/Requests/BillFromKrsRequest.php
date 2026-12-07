<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The BillFromKrsInput shape from docs/openapi.yaml.
 *
 * The rate per credit is asked for on every call because the campus has not fixed a rate
 * per programme in a table yet; the caller that issues the bill is the one that knows the
 * rate in force. `krsId` is checked against `krs`, so an unknown plan is answered 422 the
 * same way a plan that is not stored yet is — the contract declares no 404 for this path.
 */
class BillFromKrsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `can:bills.generate`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'krsId' => ['required', 'string', 'exists:krs,krs_id'],
            'ratePerCredit' => ['required', 'numeric', 'min:0'],
            'dueDate' => ['required', 'date'],
        ];
    }
}
