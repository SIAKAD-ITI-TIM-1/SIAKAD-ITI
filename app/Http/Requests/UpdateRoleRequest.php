<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The RoleUpdate shape from docs/openapi.yaml: only the name a screen shows and the description.
 *
 * The slug is absent on purpose. ERD integrity rule 25 says a system role's slug cannot change,
 * and a preset's slug is what `role_user` rows point at — so renaming the slug would silently
 * hand every holder a different role. An admin who wants a different slug creates a new role.
 */
class UpdateRoleRequest extends FormRequest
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
            'displayName' => ['required', 'string', 'max:84'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
