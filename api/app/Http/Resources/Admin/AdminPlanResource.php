<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\PlanResource;
use App\Services\Payments\GatewayRegistry;
use App\Support\BillingPeriods;
use Illuminate\Http\Request;

class AdminPlanResource extends PlanResource
{
    public function toArray(Request $request): array
    {
        // Paddle sync only matters while Paddle is an active payment method.
        $paddle = app(GatewayRegistry::class)->enabled('paddle');

        return [
            ...parent::toArray($request),
            'sort' => $this->sort,
            'public' => (bool) $this->public,
            'retired' => $this->retired_at !== null,
            'retired_at' => $this->retired_at,
            'paddle_product_id' => $this->paddle_product_id,
            'price_bdt_month' => $this->price_bdt_month === null ? null : (int) $this->price_bdt_month,
            'price_bdt_year' => $this->price_bdt_year === null ? null : (int) $this->price_bdt_year,
            'paddle_active' => $paddle,
            'usd_enabled' => BillingPeriods::usdEnabled(),
            'paddle_sync_error' => $paddle ? $this->paddle_sync_error : null,
            'containers_count' => $this->whenCounted('containers'),
            // Customers this plan is offered to (a custom plan): they can choose it even while it is hidden.
            'offered_to' => $this->whenLoaded('workspaces', fn () => $this->workspaces->map(fn ($w) => [
                'id' => $w->id, 'name' => $w->name, 'owner_email' => $w->owner?->email, 'offered_at' => $w->pivot->created_at,
            ])->values()),
        ];
    }
}
