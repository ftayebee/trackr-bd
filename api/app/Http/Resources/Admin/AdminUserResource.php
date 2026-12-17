<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_admin' => (bool) $this->is_admin,
            'email_verified' => $this->hasVerifiedEmail(),
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'disabled_at' => $this->disabled_at,
            'disabled_reason' => $this->disabled_reason,
            'last_login_at' => $this->last_login_at,
            'created_at' => $this->created_at,
            'workspaces' => $this->whenLoaded('workspaces', fn () => $this->workspaces->map(fn ($w) => [
                'id' => $w->id,
                'name' => $w->name,
                'role' => $w->pivot->role,
            ])->values()),
        ];
    }
}
