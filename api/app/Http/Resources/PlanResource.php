<?php

namespace App\Http\Resources;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Plan */
class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'request_limit' => $this->request_limit,
            'domain_limit' => $this->domain_limit,
            'log_retention_days' => $this->log_retention_days,
            'replicas' => $this->replicas,
            'price_monthly_cents' => $this->price_monthly_cents,
            'price_annual_cents' => $this->price_annual_cents,
            'features' => $this->features ?? [],
        ];
    }
}
