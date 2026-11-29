<?php

namespace App\Http\Resources;

use App\Models\User;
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
        return [
            'userId' => $this->user_id,
            'identifier' => $this->user_identifier,
            'fullName' => $this->user_full_name,
            'roles' => $this->roles->pluck('role_name')->all(),
            // The column stores the SRS 8.4 code (ID, EN); the contract spells it lower case.
            'language' => $this->user_language === null ? null : strtolower($this->user_language),
        ];
    }
}
