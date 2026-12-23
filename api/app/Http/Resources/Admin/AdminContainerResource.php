<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\ContainerResource;
use Illuminate\Http\Request;

/** A container as admins see it: the customer view plus its workspace and any complimentary plan. */
class AdminContainerResource extends ContainerResource
{
    /** Filled in by billing (Task 9): the container's subscription summary, or null. */
    public static ?\Closure $subscription = null;

    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'workspace' => $this->whenLoaded('workspace', fn () => [
                'id' => $this->workspace->id,
                'name' => $this->workspace->name,
                'suspended' => $this->workspace->suspended_at !== null,
            ]),
            'comp' => $this->comped_plan_id ? [
                'plan' => $this->compedPlan?->code,
                'until' => $this->comped_until,
            ] : null,
            'limit_overrides' => [
                'requests' => $this->request_limit_override,
                'domains' => $this->domain_limit_override,
            ],
            'period_requests' => (int) ($this->period_requests ?? 0),
            'subscription' => self::$subscription ? (self::$subscription)($this->resource) : null,
        ];
    }
}
