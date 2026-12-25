<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Region;
use Illuminate\Database\Seeder;

/**
 * Regions and plans. Idempotent: safe to run on every deploy.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $base = config('platform.tracking_base_domain');

        $regions = [
            // Global comes first: it is the default, like a Stape container with no region chosen.
            ['code' => 'global', 'name' => 'Global', 'location' => 'Worldwide', 'provider' => 'hetzner', 'sort' => 0],
            ['code' => 'eu', 'name' => 'Europe', 'location' => 'Falkenstein, DE', 'provider' => 'hetzner', 'sort' => 10],
            ['code' => 'usw', 'name' => 'US West', 'location' => 'Hillsboro, OR', 'provider' => 'hetzner', 'sort' => 10],
            ['code' => 'use', 'name' => 'US East', 'location' => 'Ashburn, VA', 'provider' => 'hetzner', 'sort' => 10],
        ];
        foreach ($regions as $r) {
            Region::updateOrCreate(['code' => $r['code']], $r + [
                'ingress_host' => "{$r['code']}.{$base}",
                'active' => true,
            ]);
        }

        $plans = [
            ['code' => 'free', 'name' => 'Free', 'request_limit' => 15_000, 'domain_limit' => 1, 'container_limit' => 1, 'log_retention_days' => 0, 'replicas' => 1,
                'prices' => ['month' => 0, 'year' => 0], 'sort' => 1,
                'features' => ['custom_loader', 'geo_headers']],
            // Taka (price_bdt_*) is in poisha; dollar prices (card, via Paddle) are in cents. Yearly is 10× monthly.
            ['code' => 'pro', 'name' => 'Pro', 'request_limit' => 500_000, 'domain_limit' => 1, 'container_limit' => 2, 'log_retention_days' => 3, 'replicas' => 1,
                'price_bdt_month' => 89_900, 'price_bdt_year' => 899_000,
                'prices' => ['month' => 900, 'year' => 9000], 'sort' => 2,
                'features' => ['logs', 'cookie_keeper', 'bot_detection', 'alerts_email']],
            ['code' => 'plus', 'name' => 'Plus', 'request_limit' => 1_500_000, 'domain_limit' => 3, 'container_limit' => 3, 'log_retention_days' => 7, 'replicas' => 1,
                'price_bdt_month' => 149_900, 'price_bdt_year' => 1_499_000,
                'prices' => ['month' => 1900, 'year' => 19000], 'sort' => 3,
                'features' => ['logs', 'cookie_keeper', 'bot_detection', 'alerts_email', 'multi_domain']],
            ['code' => 'business', 'name' => 'Business', 'request_limit' => 5_000_000, 'domain_limit' => 5, 'container_limit' => 5, 'log_retention_days' => 30, 'replicas' => 2,
                'price_bdt_month' => 449_900, 'price_bdt_year' => 4_499_000,
                'prices' => ['month' => 4900, 'year' => 49000], 'sort' => 4,
                'features' => ['logs', 'cookie_keeper', 'bot_detection', 'alerts_email', 'alerts_slack', 'alerts_webhook', 'multi_domain']],
        ];
        // Seeds create plans and their first prices only: once a plan exists, admins own its
        // limits and prices (Admin → Plans), so a deploy never overwrites them.
        foreach ($plans as $p) {
            $prices = $p['prices'];
            unset($p['prices']);
            $plan = Plan::firstOrCreate(['code' => $p['code']], $p);
            foreach ($prices as $interval => $amount) {
                if (! $plan->prices()->where('interval', $interval)->exists()) {
                    $plan->prices()->create(['interval' => $interval, 'amount_cents' => $amount, 'active' => true]);
                }
            }
        }
    }
}
