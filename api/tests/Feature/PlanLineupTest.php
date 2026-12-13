<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\PlanPrice;
use Tests\TestCase;

/** The 2026-12-14 lineup: Free, Pro, Plus, Business (spec: docs/superpowers/specs/2026-12-14-plan-lineup-design.md). */
class PlanLineupTest extends TestCase
{
    /** code => [requests, domains, log days, replicas, bdt month ৳, bdt year ৳, usd month ¢, usd year ¢, sort] */
    private const LINEUP = [
        'free' => [10_000, 1, 0, 1, null, null, 0, 0, 1],
        'pro' => [300_000, 1, 3, 1, 999, 9_990, 900, 9_000, 2],
        'plus' => [1_000_000, 3, 7, 1, 1_999, 19_990, 1_900, 19_000, 3],
        'business' => [5_000_000, 5, 30, 2, 4_999, 49_990, 4_900, 49_000, 4],
    ];

    private function assertLineup(): void
    {
        $this->assertSame(array_keys(self::LINEUP), Plan::orderBy('sort')->pluck('code')->all());
        foreach (self::LINEUP as $code => [$requests, $domains, $days, $replicas, $bdtMonth, $bdtYear, $usdMonth, $usdYear, $sort]) {
            $plan = Plan::where('code', $code)->firstOrFail();
            $this->assertSame(
                [$requests, $domains, $days, $replicas, $sort],
                [$plan->request_limit, $plan->domain_limit, $plan->log_retention_days, $plan->replicas, $plan->sort],
                $code,
            );
            // Taka is stored in poisha.
            $this->assertSame($bdtMonth === null ? null : $bdtMonth * 100, $plan->bdtPrice('month'), "$code bdt month");
            $this->assertSame($bdtYear === null ? null : $bdtYear * 100, $plan->bdtPrice('year'), "$code bdt year");
            $this->assertSame($usdMonth, $plan->activePrice('month')?->amount_cents, "$code usd month");
            $this->assertSame($usdYear, $plan->activePrice('year')?->amount_cents, "$code usd year");
            $this->assertSame(1, $plan->prices()->where('interval', 'month')->where('active', true)->count(), "$code one active month price");
        }
        $this->assertTrue(Plan::where('code', 'plus')->value('public'));
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_14_120000_set_plan_lineup.php');
    }

    public function test_a_fresh_catalog_has_the_lineup(): void
    {
        $this->assertLineup();
    }

    public function test_the_migration_moves_the_old_lineup_to_the_new_one_and_keeps_old_prices(): void
    {
        // The catalog as production had it before: Pro 500k/2 domains/$20, Business 5M/20 domains/$100, no Plus.
        Plan::where('code', 'plus')->each(function (Plan $p) {
            $p->prices()->delete();
            $p->delete();
        });
        foreach (['pro' => [500_000, 2, 3, 2, 2_000, 20_000, 2], 'business' => [5_000_000, 20, 10, 3, 10_000, 100_000, 3]] as $code => [$req, $dom, $days, $rep, $m, $y, $sort]) {
            $plan = Plan::where('code', $code)->firstOrFail();
            $plan->forceFill(['request_limit' => $req, 'domain_limit' => $dom, 'log_retention_days' => $days, 'replicas' => $rep, 'sort' => $sort, 'price_bdt_month' => null, 'price_bdt_year' => null])->save();
            $plan->prices()->delete();
            $plan->prices()->create(['interval' => 'month', 'amount_cents' => $m, 'active' => true, 'paddle_price_id' => "pri_old_{$code}_m"]);
            $plan->prices()->create(['interval' => 'year', 'amount_cents' => $y, 'active' => true]);
        }

        $this->migration()->up();

        $this->assertLineup();
        $old = PlanPrice::where('paddle_price_id', 'pri_old_pro_m')->firstOrFail();
        $this->assertFalse((bool) $old->active, 'the old Paddle price is kept, inactive');
        $this->assertSame(2_000, $old->amount_cents);

        $rows = PlanPrice::count();
        $this->migration()->up();
        $this->assertSame($rows, PlanPrice::count(), 'running it again adds nothing');
        $this->assertLineup();
    }

    public function test_the_migration_does_nothing_on_an_empty_catalog(): void
    {
        PlanPrice::query()->delete();
        Plan::query()->whereNotIn('code', ['free'])->delete();
        Plan::where('code', 'free')->each(fn (Plan $p) => $p->containers()->exists() ?: $p->delete());

        $this->migration()->up();

        $this->assertSame(0, Plan::count(), 'fresh installs get plans from the seeder, not the migration');
    }
}
