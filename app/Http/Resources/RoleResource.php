<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One role as the contract shapes it: the slug the code names, the name a screen shows, the
 * two flags that decide whether it may be deleted, and the matrix it holds.
 *
 * `permissions` arrives already grouped by RbacService — each item is a permission id and the
 * scope that code reaches for this role, never a bare code, because the scope is what makes
 * `krs.view` a different grant for a student and for their advisor.
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'roleId' => $this->role_id,
            'name' => $this->role_name,
            'displayName' => $this->role_display_name,
            'isSystem' => (bool) $this->role_is_system,
            'isPreset' => (bool) $this->role_is_preset,
            'description' => $this->role_description,
            'permissions' => $this->permissions ?? [],
            'createdAt' => $this->role_created_at,
            'updatedAt' => $this->role_updated_at,
        ];
    }
}
