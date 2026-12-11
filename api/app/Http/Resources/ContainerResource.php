<?php

namespace App\Http\Resources;

use App\Enums\DomainStatus;
use App\Models\Container;
use App\Services\Runtime\CertificateIssuer;
use App\Services\Runtime\ContainerProvisioner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Container */
class ContainerResource extends JsonResource
{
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
            'has_config' => $this->gtm_container_id !== null,
            'gtm_container_id' => $this->gtm_container_id,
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
            'runtime_simulated' => app(ContainerProvisioner::class)->isSimulated(),
            'certificates_simulated' => app(CertificateIssuer::class)->isSimulated(),
            'provisioned_at' => $this->provisioned_at,
            'created_at' => $this->created_at,
        ];
    }

    /** URL users should hit for a host: https in production, http://…:8780 on the local gateway. */
    public static function publicUrl(string $host): string
    {
        $port = config('platform.gateway.public_port');

        return config('platform.gateway.public_scheme', 'https').'://'.$host.($port ? ':'.$port : '');
    }
}
