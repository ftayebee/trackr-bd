<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\ContainerResource;
use Illuminate\Http\Request;

/** A container as admins see it: the customer view plus its account (workspace), whose plan it is on. */
class AdminContainerResource extends ContainerResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'workspace' => $this->whenLoaded('workspace', fn () => [
                'id' => $this->workspace->id,
                'name' => $this->workspace->name,
                'suspended' => $this->workspace->suspended_at !== null,
                'plan' => $this->workspace->plan ? ['code' => $this->workspace->plan->code, 'name' => $this->workspace->plan->name] : null,
                'comp' => $this->workspace->comped_plan_id ? ['plan' => $this->workspace->compedPlan?->code, 'until' => $this->workspace->comped_until] : null,
            ]),
            'limit_overrides' => [
                'domains' => $this->domain_limit_override,
            ],
            'period_requests' => (int) ($this->period_requests ?? 0),
        ];
    }
}
