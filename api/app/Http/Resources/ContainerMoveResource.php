<?php

namespace App\Http\Resources;

use App\Models\ContainerMove;
use App\Models\Domain;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Needs the move's `container` with its region and waitingDomains.
 *
 * @mixin ContainerMove
 */
class ContainerMoveResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->currentStatus(),
            'from' => $this->from->only(['code', 'name']),
            'to' => $this->to->only(['code', 'name']),
            'error' => $this->currentError(),
            // The container's, not only this move's: after a failed second move the first one's domains still block resume.
            'pending_domains' => $this->container->waitingDomains->map(fn (Domain $domain) => [
                'id' => $domain->id,
                'host' => $domain->host,
                'status' => $domain->status,
                'record' => $domain->recordIn($this->container->region),
            ])->all(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
