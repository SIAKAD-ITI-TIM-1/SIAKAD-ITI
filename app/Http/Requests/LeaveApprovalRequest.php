<?php

namespace App\Http\Requests;

use App\Services\LeaveService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The LeaveApprovalInput shape from docs/openapi.yaml.
 *
 * The stage names one of the three levels and the decision is either an approval or a
 * rejection. A rejection must say why: AC 3 of FR-T1-060 asks the chain to stop with the
 * note filled, and an empty note would leave the student without the reason.
 */
class LeaveApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries the three approving roles; which stage a caller may decide is
        // checked in the controller, because the stage arrives in the body.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'stage' => ['required', 'string', Rule::in(LeaveService::STAGES)],
            'decision' => ['required', 'string', Rule::in([LeaveService::DECISION_APPROVED, LeaveService::DECISION_REJECTED])],
            'note' => ['nullable', 'string', 'max:255', 'required_if:decision,'.LeaveService::DECISION_REJECTED],
        ];
    }
}
