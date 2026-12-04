<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One entry of the permission catalogue. The label is derived from the code by the seeder
 * ("KRS · submit"); the description is empty until the admin screen needs one, which is the
 * only place that knows how the matrix should read.
 */
class PermissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'permissionId' => $this->permission_id,
            'code' => $this->permission_code,
            'group' => $this->permission_group,
            'label' => $this->permission_label,
            'description' => $this->permission_description,
        ];
    }
}
