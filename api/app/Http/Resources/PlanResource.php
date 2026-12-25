<?php

namespace App\Http\Resources;

use App\Models\Plan;
use App\Support\BdtPrice;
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
            'container_limit' => $this->container_limit,
            'log_retention_days' => $this->log_retention_days,
            'replicas' => $this->replicas,
            'features' => $this->features ?? [],
            'prices' => self::prices($this->resource),
            'bdt' => BdtPrice::all($this->resource),
        ];
    }

    /** Active prices by interval: {month: {amount_cents, price_id}|null, year: …}. */
    public static function prices(Plan $plan): array
    {
        $out = [];
        foreach (['month', 'year'] as $interval) {
            $price = $plan->activePrice($interval);
            $out[$interval] = $price ? ['amount_cents' => $price->amount_cents, 'price_id' => $price->paddle_price_id] : null;
        }

        return $out;
    }
}
