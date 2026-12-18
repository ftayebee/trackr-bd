<?php

namespace App\Http\Resources\Admin;

use App\Models\PlanRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PlanRequest */
class AdminPlanRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'company' => $this->company,
            'website' => $this->website,
            'monthly_requests' => $this->monthly_requests,
            'domains' => $this->domains,
            'message' => $this->message,
            'status' => $this->status,
            'admin_note' => $this->admin_note,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email] : null,
            'workspace' => $this->workspace ? ['id' => $this->workspace->id, 'name' => $this->workspace->name] : null,
            'plan' => $this->plan ? ['id' => $this->plan->id, 'code' => $this->plan->code, 'name' => $this->plan->name] : null,
            'handled_at' => $this->handled_at,
            'created_at' => $this->created_at,
        ];
    }
}
