<?php

namespace App\Http\Resources;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Models\Container;
use App\Services\Runtime\CertificateIssuer;
use App\Services\Runtime\ContainerProvisioner;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Container */
class ContainerResource extends JsonResource
{
    /** What every response with a container loads. The list stops here; one container uses pageRelations(). */
    public const RELATIONS = [
        'region', 'plan', 'workspace.plan', 'openMove.from', 'openMove.to', 'waitingDomains',
    ];

    /**
     * What the container page needs from any answer: the domains too, or server_url falls back to the built-in URL.
     *
     * @return array<int|string, mixed>
     */
    public static function pageRelations(): array
    {
        return [
            ...self::RELATIONS,
            'domains' => fn ($query) => $query->orderBy('kind')->orderBy('created_at'),
            'domains.container.region',
        ];
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'public_id' => $this->public_id,
            'workspace_id' => $this->workspace_id,
            'name' => $this->name,
            'status' => $this->status,
            'status_reason' => $this->status_reason,
            'limit_state' => $this->limit_state,
            'domains_grace_until' => $this->domains_grace_until,
            'usage' => $this->whenLoaded('plan', fn () => self::usage($this->resource)),
            // The limits that apply: an admin's custom limits where set, else the plan's.
            'limits' => $this->whenLoaded('plan', fn () => [
                'requests' => $this->resource->requestLimit(),
                'domains' => $this->resource->domainLimit(),
                'custom' => $this->resource->hasCustomLimits(),
            ]),
            'has_config' => $this->gtm_container_id !== null,
            'gtm_container_id' => $this->gtm_container_id,
            'web_gtm_id' => $this->web_gtm_id,
            'gtm_serving_path' => $this->gtm_serving_path,
            'geo_headers' => (bool) $this->geo_headers,
            'geo_headers_available' => (bool) config('platform.geo_headers'),
            'can_resume' => $this->status === ContainerStatus::Paused && $this->resource->resumeBlocked() === null,
            'resume_blocked' => $this->resource->resumeBlocked(),
            'move' => $this->openMove ? new ContainerMoveResource($this->openMove->setRelation('container', $this->resource->withoutRelation('openMove'))) : null,
            'builtin_url' => self::publicUrl($this->builtinHost()),
            // What to enter in GTM as the server container URL: an active custom domain, else the built-in URL.
            'server_url' => self::publicUrl(
                ($this->relationLoaded('domains') ? $this->domains->first(fn ($d) => $d->kind === 'custom' && $d->status === DomainStatus::Active)?->host : null)
                    ?? $this->builtinHost()
            ),
            'region' => new RegionResource($this->whenLoaded('region')),
            'plan' => new PlanResource($this->whenLoaded('plan')),
            'domains' => DomainResource::collection($this->whenLoaded('domains')),
            'domains_count' => $this->whenCounted('domains'),
            'api_key_hint' => $this->api_key_hint ? '••••'.$this->api_key_hint : null,
            // Why GTM Preview is unavailable, when its server failed to start (already scrubbed of the config).
            'preview_error' => $this->runtime['preview_error'] ?? null,
            'runtime_simulated' => app(ContainerProvisioner::class)->isSimulated(),
            'certificates_simulated' => app(CertificateIssuer::class)->isSimulated(),
            'provisioned_at' => $this->provisioned_at,
            'first_request_at' => $this->first_request_at,
            'setup_progress' => (object) ($this->setup_progress ?? []),
            'created_at' => $this->created_at,
        ];
    }

    /** URL users should hit for a host: https in production, http://…:8780 on the local gateway. */
    public static function publicUrl(string $host): string
    {
        $port = config('platform.gateway.public_port');

        return config('platform.gateway.public_scheme', 'https').'://'.$host.($port ? ':'.$port : '');
    }

    /**
     * This window's requests for the usage meter. Requests are one pool per account: requests and limit are the
     * account's, container_requests this container's part of them.
     */
    public static function usage(Container $c): array
    {
        $w = $c->workspace;
        $limit = $w->requestLimit();
        $requests = (int) $w->period_requests;
        $graceDays = (int) Settings::get('limits.grace_days');

        return [
            'requests' => $requests,
            'container_requests' => (int) $c->period_requests,
            'limit' => $limit,
            'percent' => $limit > 0 ? (int) floor($requests / $limit * 100) : 0,
            'state' => $w->limit_state,
            'window_started_at' => $w->period_started_at,
            'window_ends_at' => $w->period_ends_at,
            'grace_ends_at' => $w->grace_started_at && $w->limit_state === 'grace' ? $w->grace_started_at->copy()->addDays($graceDays) : null,
        ];
    }
}
