<?php

use App\Models\Plan;
use App\Services\PlanLimitsChanged;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The 2026-12-14 lineup on installs that already have plans: Pro and Business get the new limits and
 * prices, Plus is created. Seeds never overwrite plans (admins own them), so this one-time move is a
 * migration. Old prices are deactivated, never deleted (subscriptions and Paddle IDs may point at them).
 * Values are written out here, not read from the seeder, so later seeder edits can't change history.
 * An empty catalog is left alone: fresh installs get the lineup from CatalogSeeder.
 * Afterwards, containers on these plans get what an admin's limit change gives them: new limits at the
 * gateway, usage re-checked, and the 14-day notice where custom domains are over the new limit.
 */
return new class extends Migration
{
    private const PLANS = [
        // code => [name, requests, domains, log days, replicas, bdt month (poisha), bdt year, usd month (cents), usd year, sort, features]
        'pro' => ['Pro', 300_000, 1, 3, 1, 99_900, 999_000, 900, 9_000, 2, ['logs', 'cookie_keeper', 'bot_detection', 'alerts_email']],
        'plus' => ['Plus', 1_000_000, 3, 7, 1, 199_900, 1_999_000, 1_900, 19_000, 3, ['logs', 'cookie_keeper', 'bot_detection', 'alerts_email', 'multi_domain']],
        'business' => ['Business', 5_000_000, 5, 30, 2, 499_900, 4_999_000, 4_900, 49_000, 4, ['logs', 'cookie_keeper', 'bot_detection', 'alerts_email', 'alerts_slack', 'alerts_webhook', 'multi_domain']],
    ];

    public function up(): void
    {
        if (! DB::table('plans')->exists()) {
            return;
        }

        DB::transaction(function () {
            $now = now();
            foreach (self::PLANS as $code => [$name, $requests, $domains, $days, $replicas, $bdtMonth, $bdtYear, $usdMonth, $usdYear, $sort, $features]) {
                $values = [
                    'request_limit' => $requests, 'domain_limit' => $domains, 'log_retention_days' => $days, 'replicas' => $replicas,
                    'price_bdt_month' => $bdtMonth, 'price_bdt_year' => $bdtYear, 'sort' => $sort, 'updated_at' => $now,
                ];
                $id = DB::table('plans')->where('code', $code)->value('id');
                if ($id) {
                    DB::table('plans')->where('id', $id)->update($values);
                } else {
                    $id = DB::table('plans')->insertGetId($values + [
                        'code' => $code, 'name' => $name, 'features' => json_encode($features), 'public' => true, 'created_at' => $now,
                    ]);
                }

                foreach (['month' => $usdMonth, 'year' => $usdYear] as $interval => $cents) {
                    $active = DB::table('plan_prices')->where('plan_id', $id)->where('interval', $interval)->where('active', true);
                    if ((clone $active)->count() === 1 && (int) (clone $active)->value('amount_cents') === $cents) {
                        continue;
                    }
                    (clone $active)->update(['active' => false, 'updated_at' => $now]);
                    DB::table('plan_prices')->insert([
                        'plan_id' => $id, 'interval' => $interval, 'amount_cents' => $cents, 'active' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        });

        foreach (Plan::whereIn('code', array_keys(self::PLANS))->get() as $plan) {
            app(PlanLimitsChanged::class)->apply($plan);
        }
    }

    public function down(): void
    {
        // A pricing change: rolling back the schema does not roll back prices. Change them in Admin → Plans.
    }
};
