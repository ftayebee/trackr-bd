<?php

namespace App\Http\Resources;

use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Workspace */
class WorkspaceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $role = $this->pivot?->role ?? $request->user()?->roleIn($this->resource)?->value;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'owner_id' => $this->owner_id,
            'role' => $role,
            'containers_count' => $this->whenCounted('containers'),
            'members_count' => $this->whenCounted('members'),
            'suspended' => $this->suspended_at !== null,
            'suspended_reason' => $this->suspended_reason,
            'created_at' => $this->created_at,
        ];
    }
}
