<?php

namespace App\Http\Resources;

use App\Services\Runtime\ContainerProvisioner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Container */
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
            'builtin_url' => 'https://'.$this->builtinHost(),
            'region' => new RegionResource($this->whenLoaded('region')),
            'plan' => new PlanResource($this->whenLoaded('plan')),
            'domains' => DomainResource::collection($this->whenLoaded('domains')),
            'domains_count' => $this->whenCounted('domains'),
            'api_key_hint' => $this->api_key_hint ? '••••'.$this->api_key_hint : null,
            'runtime_simulated' => app(ContainerProvisioner::class)->isSimulated(),
            'provisioned_at' => $this->provisioned_at,
            'created_at' => $this->created_at,
        ];
    }
}
