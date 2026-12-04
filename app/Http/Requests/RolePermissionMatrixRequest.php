<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The RolePermissionMatrixInput shape from docs/openapi.yaml: the whole matrix of one role,
 * replaced in one call.
 *
 * A pair per item, never a bare code, because the scope is part of the grant: `krs.view` is
 * SELF for a student and STUDY_PROGRAM for their advisor, and a matrix that dropped the scope
 * would silently widen or narrow what the role may read.
 */
class RolePermissionMatrixRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `can:rbac.roles.manage`; this class only shapes input.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'items' => ['present', 'array'],
            'items.*.permissionId' => ['required', 'string', 'distinct', 'exists:permissions,permission_id'],
            'items.*.dataScope' => ['required', 'string', 'in:SELF,STUDY_PROGRAM,FACULTY,UNIVERSITY'],
        ];
    }
}
