<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Roles are queried instead of read from the loaded relation, so a role taken away in
        // the database stops working with the next request (FR-T1-002 AC 2, CR-2026-10 Fase 0).
        $roles = $this->roles()->pluck('role_name')->all();

        return [
            'userId' => $this->user_id,
            'identifier' => $this->user_identifier,
            'fullName' => $this->user_full_name,
            'roles' => $roles,
            // Fase 0 of CR-2026-10: the codes the caller's roles carry, so a page can ask
            // "may I?" without knowing role names. Additive; `roles` keeps its shape.
            'permissions' => PermissionCatalog::forRoles($roles),
            // The column stores the SRS 8.4 code (ID, EN); the contract spells it lower case.
            'language' => $this->user_language === null ? null : strtolower($this->user_language),
        ];
    }
}
