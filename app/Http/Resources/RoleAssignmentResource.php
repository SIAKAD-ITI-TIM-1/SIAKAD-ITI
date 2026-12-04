<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One role assignment as the contract shapes it: the row id, whose it is, which role, the name
 * that role carries, the unit it applies to, and who handed it out.
 *
 * `unitId` is null for a SELF or UNIVERSITY role — a student's own authority has no programme to
 * name — and the controller refuses an assignment that fills it for such a role.
 */
class RoleAssignmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'roleUserId' => $this->role_user_id,
            'userId' => $this->role_user_user_id,
            'roleId' => $this->role_user_role_id,
            'roleName' => $this->role_name,
            'unitId' => $this->role_user_unit_id,
            'assignedBy' => $this->role_user_assigned_by,
            'createdAt' => $this->role_user_created_at,
        ];
    }
}
