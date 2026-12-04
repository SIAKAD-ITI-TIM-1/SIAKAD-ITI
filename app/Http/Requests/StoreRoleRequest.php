<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The RoleInput shape from docs/openapi.yaml: the slug an admin chooses and the name a screen
 * shows. A duplicate name is answered as a validation error on `name`, because the contract
 * declares no 409 for this path — unlike a course code, which has its own DUPLICATE_RESOURCE.
 */
class StoreRoleRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:32'],
            'displayName' => ['required', 'string', 'max:84'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
