<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\PlanPrice;
use App\Services\Payments\GatewayRegistry;
use App\Support\PlatformEvents;
use Illuminate\Support\Facades\DB;

/**
 * Keeps each plan's Paddle product and prices in step with the database. A price change makes a
 * new Paddle price and archives the old one; subscribers on the old price keep it. While Paddle is
 * not an active payment method (switched off, or missing its keys) nothing is sent and no error is kept.
 */
class PlanSync
{
    public function __construct(private readonly PaddleClient $paddle, private readonly GatewayRegistry $gateways) {}

    public function active(): bool
    {
        return $this->gateways->enabled('paddle');
    }

    public function syncPlan(Plan $plan): void
    {
        if (! $this->active()) {
            if ($plan->paddle_sync_error !== null) {
                $plan->forceFill(['paddle_sync_error' => null])->save();
            }

            return;
        }

        try {
            if (! $plan->paddle_product_id) {
                $plan->forceFill(['paddle_product_id' => $this->paddle->createProduct($plan->name)['id']])->save();
            } elseif ($plan->wasChanged('name')) {
                $this->paddle->updateProduct($plan->paddle_product_id, ['name' => $plan->name]);
            }

            foreach ($plan->activePrices()->whereNull('paddle_price_id')->where('amount_cents', '>', 0)->get() as $price) {
                $created = $this->paddle->createPrice(
                    $plan->paddle_product_id, $price->amount_cents, $price->interval,
                    $plan->name.' '.($price->interval === 'year' ? 'annual' : 'monthly'),
                );
                $price->forceFill(['paddle_price_id' => $created['id']])->save();
            }

            $plan->forceFill(['paddle_sync_error' => null])->save();
        } catch (PaddleException $e) {
            $this->failed($plan, $e);
        }
    }

    /** Replace the active price for an interval; null removes the interval. */
    public function changePrice(Plan $plan, string $interval, ?int $amountCents): ?PlanPrice
    {
        $current = $plan->activePrices()->where('interval', $interval)->first();
        if ($current && $current->amount_cents === $amountCents) {
            $this->syncPlan($plan);

            return $current->fresh();
        }

        $new = DB::transaction(function () use ($plan, $interval, $amountCents, $current) {
            $current?->forceFill(['active' => false])->save();

            return $amountCents === null ? null
                : $plan->prices()->create(['interval' => $interval, 'amount_cents' => $amountCents, 'active' => true]);
        });

        $this->syncPlan($plan);
        if ($current?->paddle_price_id && $this->active()) {
            try {
                $this->paddle->archivePrice($current->paddle_price_id);
            } catch (PaddleException $e) {
                $this->failed($plan, $e);
            }
        }

        return $new?->fresh();
    }

    private function failed(Plan $plan, PaddleException $e): void
    {
        $plan->forceFill(['paddle_sync_error' => $e->getMessage()])->save();
        if (PaddleClient::configured()) {
            PlatformEvents::fire('paddle.sync_failed', ['plan' => $plan->code, 'summary' => "{$plan->name}: {$e->getMessage()}"]);
        }
    }
}
