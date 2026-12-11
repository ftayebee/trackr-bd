<?php

namespace App\Http\Resources;

use App\Models\WorkspaceInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkspaceInvitation */
class InvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'role' => $this->role,
            'workspace' => ['id' => $this->workspace_id, 'name' => $this->workspace?->name],
            'invited_by' => $this->inviter?->name,
            'expires_at' => $this->expires_at,
            'accepted_at' => $this->accepted_at,
            'pending' => $this->isPending(),
        ];
    }
}
