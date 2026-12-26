<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Support\PlanFeatures;
use Tests\Support\FakePaddle;
use Tests\TestCase;

/** A plan lists only features the product has: the pricing page shows each listed feature as included. */
class PlanFeaturesTest extends TestCase
{
    private function migration(): object
    {
        return require database_path('migrations/2026_12_26_084355_remove_unbuilt_plan_features.php');
    }

    public function test_a_fresh_catalog_lists_only_features_the_product_has(): void
    {
        foreach (Plan::all() as $plan) {
            $this->assertSame([], array_values(array_diff($plan->features, array_keys(PlanFeatures::ALL))), $plan->code);
        }
    }

    public function test_the_migration_takes_unbuilt_features_off_plans_and_keeps_the_rest(): void
    {
        // The catalog as production had it: power-up names on plans, with nothing behind them.
        Plan::where('code', 'free')->firstOrFail()->update(['features' => ['custom_loader', 'geo_headers']]);
        Plan::where('code', 'business')->firstOrFail()->update([
            'features' => ['logs', 'cookie_keeper', 'bot_detection', 'alerts_email', 'alerts_slack', 'alerts_webhook', 'multi_domain'],
        ]);
        $pro = Plan::where('code', 'pro')->firstOrFail();

        $this->migration()->up();

        $this->assertSame([], Plan::where('code', 'free')->firstOrFail()->features);
        $this->assertSame(['logs', 'alerts_email', 'multi_domain'], Plan::where('code', 'business')->firstOrFail()->features);
        $this->assertSame($pro->features, $pro->fresh()->features, 'a plan with nothing to remove is left as it was');
    }

    public function test_an_admin_cannot_put_an_unbuilt_feature_on_a_plan(): void
    {
        FakePaddle::install();
        $this->actingAs($this->platformAdmin());

        $this->postJson('/api/v1/admin/plans', [
            'code' => 'agency', 'name' => 'Agency', 'request_limit' => 20_000_000, 'domain_limit' => 50,
            'log_retention_days' => 30, 'replicas' => 3, 'features' => ['logs', 'cookie_keeper'],
        ])->assertUnprocessable()->assertJsonValidationErrors('features.1');

        $this->assertFalse(Plan::where('code', 'agency')->exists());
    }
}
