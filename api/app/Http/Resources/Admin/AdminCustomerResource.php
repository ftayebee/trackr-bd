<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\ContainerResource;
use App\Http\Resources\DomainResource;
use App\Http\Resources\PlanResource;
use App\Http\Resources\RegionResource;
use App\Models\Workspace;
use App\Support\AccountRemoval;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A customer (workspace) as admins see it. The list carries counts; the detail
 * (members/containers loaded) carries everything under it.
 *
 * @mixin Workspace
 */
class AdminCustomerResource extends JsonResource
{
    /** Filled in by billing (Task 8); null until a workspace has a billing account. */
    public static ?\Closure $billing = null;

    /** Filled in by billing (Task 9): extra list fields (mrr_cents, paid_containers) and detail subscriptions. */
    public static ?\Closure $summary = null;

    public static ?\Closure $subscriptions = null;

    public function toArray(Request $request): array
    {
        $containers = $this->relationLoaded('containers') ? $this->containers : collect();
        $containers->each(fn ($c) => $c->setRelation('workspace', $this->resource));

        return [
            'id' => $this->id,
            'name' => $this->name,
            'billing_country' => $this->billing_country,
            'suspended' => $this->suspended_at !== null,
            'suspended_at' => $this->suspended_at,
            'suspended_reason' => $this->suspended_reason,
            'created_at' => $this->created_at,
            // The account's plan: it covers every container, with one shared monthly request pool.
            'plan' => $this->whenLoaded('plan', fn () => [
                'code' => $this->plan->code,
                'name' => $this->plan->name,
                'comp' => $this->comped_plan_id ? ['plan' => $this->compedPlan?->code, 'until' => $this->comped_until] : null,
                'past_due' => $this->billing_state === 'past_due',
                'limits' => [
                    'requests' => $this->resource->requestLimit(),
                    'plan_requests' => (int) $this->plan->request_limit,
                    'containers' => $this->resource->containerLimit(),
                    'plan_containers' => $this->plan->container_limit,
                    'domains_per_container' => (int) $this->plan->domain_limit,
                ],
                'request_limit_override' => $this->request_limit_override,
                'container_limit_override' => $this->container_limit_override,
                'usage' => [
                    'requests' => (int) $this->period_requests,
                    'state' => $this->limit_state,
                    'window_ends_at' => $this->period_ends_at,
                ],
            ]),
            'owner' => $this->whenLoaded('owner', fn () => $this->owner ? [
                'id' => $this->owner->id,
                'name' => $this->owner->name,
                'email' => $this->owner->email,
                'email_verified' => $this->owner->hasVerifiedEmail(),
                'disabled' => $this->owner->disabled_at !== null,
                ...($this->detail() ? [
                    'disabled_reason' => $this->owner->disabled_reason,
                    'two_factor_enabled' => $this->owner->hasTwoFactorEnabled(),
                    'intended_plan' => $this->owner->intended_plan,
                    'last_login_at' => $this->owner->last_login_at,
                    'removable' => AccountRemoval::removable($this->owner, $this->resource, $request->user()),
                ] : []),
            ] : null),
            'members_count' => $this->whenCounted('members'),
            'containers_by_status' => (object) $containers->countBy(fn ($c) => $c->status->value)->all(),
            'members' => $this->when($this->detail(), fn () => $this->members->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'email' => $m->email,
                'role' => $m->pivot->role,
                'two_factor_enabled' => $m->hasTwoFactorEnabled(),
                'disabled' => $m->disabled_at !== null,
            ])->values()),
            'containers' => $this->when($this->detail(), fn () => $containers->map(fn ($c) => [
                'id' => $c->id,
                'public_id' => $c->public_id,
                'name' => $c->name,
                'status' => $c->status,
                'status_reason' => $c->status_reason,
                'limit_state' => $c->limit_state,
                'region' => new RegionResource($c->region),
                'plan' => new PlanResource($c->plan),
                'period_requests' => (int) ($c->period_requests ?? 0),
                'usage' => ContainerResource::usage($c),
                'created_at' => $c->created_at,
            ])->values()),
            'domains' => $this->when($this->detail(), fn () => DomainResource::collection(
                $containers->flatMap->domains->values()
            )),
            'billing' => $this->when($this->detail(), fn () => self::$billing ? (self::$billing)($this->resource) : null),
            'subscriptions' => $this->when($this->detail() && self::$subscriptions, fn () => (self::$subscriptions)($this->resource)),
            ...(self::$summary ? (self::$summary)($this->resource) : []),
        ];
    }

    private function detail(): bool
    {
        return $this->relationLoaded('members');
    }
}
