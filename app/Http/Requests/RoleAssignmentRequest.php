<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The RoleAssignmentInput shape from docs/openapi.yaml: which role, and for which unit.
 *
 * The unit is optional in the body but not in the rule: RbacService refuses an empty one for a
 * role whose codes reach across a study programme, and refuses a filled one for a role that only
 * ever reads its own rows. That check needs the matrix, so it lives in the service rather than
 * here.
 */
class RoleAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `can:rbac.users.assign_role`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'roleId' => ['required', 'string', 'exists:roles,role_id'],
            'unitId' => ['sometimes', 'nullable', 'string', 'exists:units,unit_id'],
        ];
    }
}
