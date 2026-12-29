<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Services\PhoneVerifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'needs_verification' => $this->needsVerification(),
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'two_factor_pending' => $this->two_factor_secret !== null && $this->two_factor_confirmed_at === null,
            'current_workspace_id' => $this->current_workspace_id,
            'is_admin' => $this->is_admin,
            'intended_plan' => $this->pendingPlanIntent(),
            'locale' => $this->followUpLocale(),
            'phone' => $this->phone,
            'phone_pending' => PhoneVerifier::pendingFor($this->resource),
            'sms_opt_in' => $this->sms_opt_in_at !== null,
            'marketing_opt_in' => $this->marketing_opt_in_at !== null,
            'unsubscribed' => $this->unsubscribed_at !== null,
            'created_at' => $this->created_at,
        ];
    }
}
