<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Region;
use Illuminate\Database\Seeder;

/**
 * Regions and plans. Idempotent: safe to run on every deploy.
 * Prices are PLACEHOLDERS until the pricing decision (Doc 7 C5) is made.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $base = config('platform.tracking_base_domain');

        $regions = [
            ['code' => 'eu', 'name' => 'Europe', 'location' => 'Falkenstein, DE', 'provider' => 'hetzner'],
            ['code' => 'usw', 'name' => 'US West', 'location' => 'Hillsboro, OR', 'provider' => 'hetzner'],
            ['code' => 'use', 'name' => 'US East', 'location' => 'Ashburn, VA', 'provider' => 'hetzner'],
        ];
        foreach ($regions as $r) {
            Region::updateOrCreate(['code' => $r['code']], $r + [
                'ingress_host' => "{$r['code']}.{$base}",
                'active' => true,
            ]);
        }

        $plans = [
            ['code' => 'free', 'name' => 'Free', 'request_limit' => 10_000, 'domain_limit' => 1, 'log_retention_days' => 0, 'replicas' => 1,
                'price_monthly_cents' => 0, 'price_annual_cents' => 0, 'sort' => 1,
                'features' => ['soft_block_over_limit', 'custom_loader', 'geo_headers']],
            ['code' => 'pro', 'name' => 'Pro', 'request_limit' => 500_000, 'domain_limit' => 2, 'log_retention_days' => 3, 'replicas' => 2,
                'price_monthly_cents' => 2000, 'price_annual_cents' => 20000, 'sort' => 2,
                'features' => ['logs', 'cookie_keeper', 'bot_detection', 'alerts_email']],
            ['code' => 'business', 'name' => 'Business', 'request_limit' => 5_000_000, 'domain_limit' => 20, 'log_retention_days' => 10, 'replicas' => 3,
                'price_monthly_cents' => 10000, 'price_annual_cents' => 100000, 'sort' => 3,
                'features' => ['logs', 'cookie_keeper', 'bot_detection', 'alerts_email', 'alerts_slack', 'alerts_webhook', 'multi_domain', 'grace_period']],
        ];
        foreach ($plans as $p) {
            Plan::updateOrCreate(['code' => $p['code']], $p);
        }
    }
}
