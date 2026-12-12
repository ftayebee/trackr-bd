<?php

namespace App\Http\Resources;

use App\Models\Domain;
use App\Services\Dns\DnsSimulator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Domain */
class DomainResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'container_id' => $this->container_id,
            'host' => $this->host,
            'kind' => $this->kind,
            'record_type' => $this->record_type,
            'expected_target' => $this->expected_target,
            'status' => $this->status,
            'status_reason' => $this->status_reason,
            'observed' => $this->observed,
            'records' => $this->when(! $this->isBuiltin() && $this->relationLoaded('container'), fn () => $this->requiredRecords()),
            'check_attempts' => $this->check_attempts,
            'last_checked_at' => $this->last_checked_at,
            'next_check_at' => $this->next_check_at,
            'verified_at' => $this->verified_at,
            'cert_expires_at' => $this->cert_expires_at,
            'warnings' => $this->resource->warnings,
            // Local dev only: the dashboard shows the Simulate DNS panel.
            'dns_simulated' => DnsSimulator::enabled(),
            'created_at' => $this->created_at,
        ];
    }
}
