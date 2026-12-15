<?php

namespace App\Support;

use App\Models\Plan;

/**
 * The taka price shown beside USD, in whole taka, for display only (homepage, docs, plan
 * cards). The plan's admin-set BDT price (stored in poisha) wins; otherwise USD ×
 * billing.bdt_per_usd, rounded to the nearest ৳10. Taka checkout does not use this: it
 * charges only admin-set prices (Plan::bdtPrice, poisha), so a rate estimate is never billed.
 */
class BdtPrice
{
    /** Whole taka, or null when the plan has neither an admin BDT price nor a USD price. */
    public static function for(Plan $plan, string $interval): ?int
    {
        $admin = $plan->bdtPrice($interval);
        if ($admin !== null) {
            return intdiv($admin, 100);
        }
        $price = $plan->activePrice($interval);
        if (! $price) {
            return null;
        }

        return (int) (round($price->amount_cents / 100 * (float) Settings::get('billing.bdt_per_usd') / 10) * 10);
    }

    /** @return array<string, ?int> whole taka for each period on offer (BillingPeriods::enabled), shortest first */
    public static function all(Plan $plan): array
    {
        return collect(BillingPeriods::enabled())->mapWithKeys(fn ($i) => [$i => self::for($plan, $i)])->all();
    }
}
