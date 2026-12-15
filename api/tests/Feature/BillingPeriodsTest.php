<?php

namespace Tests\Feature;

use App\Support\BillingPeriods;
use App\Support\Settings;
use Tests\TestCase;

class BillingPeriodsTest extends TestCase
{
    public function test_longer_periods_cost_the_monthly_price_times_months_less_their_discount_in_whole_taka(): void
    {
        $this->assertSame(99900, BillingPeriods::takaPoisha(99900, 'month'));
        $this->assertSame(284700, BillingPeriods::takaPoisha(99900, 'quarter')); // 2997 - 5% = 2847.15
        $this->assertSame(539500, BillingPeriods::takaPoisha(99900, 'half'));    // 5994 - 10% = 5394.6
        $this->assertSame(995000, BillingPeriods::takaPoisha(99900, 'year'));    // 11988 - 17% = 9950.04
    }

    public function test_a_zero_discount_is_exactly_the_monthly_price_times_months(): void
    {
        Settings::put('billing.periods.half.discount', 0);

        $this->assertSame(0, BillingPeriods::discount('half'));
        $this->assertSame(599400, BillingPeriods::takaPoisha(99900, 'half'));
    }

    public function test_the_admin_sets_each_discount(): void
    {
        Settings::put('billing.periods.year.discount', 20);

        $this->assertSame(959000, BillingPeriods::takaPoisha(99900, 'year')); // 11988 - 20% = 9590.4
    }

    public function test_a_switched_off_period_is_not_offered_but_monthly_always_is(): void
    {
        $this->assertSame(['month', 'quarter', 'half', 'year'], BillingPeriods::enabled());

        Settings::put('billing.periods.half.enabled', false);
        Settings::put('billing.periods.quarter.enabled', false);

        $this->assertSame(['month', 'year'], BillingPeriods::enabled());
    }

    public function test_the_public_list_gives_months_and_discounts_of_the_periods_on_offer(): void
    {
        Settings::put('billing.periods.quarter.enabled', false);

        $this->assertSame([
            ['interval' => 'month', 'months' => 1, 'discount' => 0],
            ['interval' => 'half', 'months' => 6, 'discount' => 10],
            ['interval' => 'year', 'months' => 12, 'discount' => 17],
        ], BillingPeriods::forPublic());
    }

    public function test_usd_is_offered_until_switched_off_and_only_monthly_or_yearly(): void
    {
        $this->assertTrue(BillingPeriods::usdEnabled());
        Settings::put('billing.usd_enabled', false);
        $this->assertFalse(BillingPeriods::usdEnabled());
        $this->assertSame(['month', 'year'], BillingPeriods::USD);
    }

    public function test_each_period_has_a_length_and_a_label(): void
    {
        $this->assertSame([1, 3, 6, 12], array_map(BillingPeriods::months(...), BillingPeriods::ALL));
        $this->assertSame(['monthly', 'every 3 months', 'every 6 months', 'yearly'], array_map(BillingPeriods::label(...), BillingPeriods::ALL));
    }

    public function test_the_admin_settings_page_saves_the_switch_and_the_discounts(): void
    {
        $this->actingAs($this->platformAdmin())->patchJson('/api/v1/admin/settings', ['billing' => [
            'usd_enabled' => false,
            'periods' => ['quarter' => ['enabled' => false, 'discount' => 7], 'year' => ['discount' => 25]],
        ]])->assertOk();

        $this->assertFalse(BillingPeriods::usdEnabled());
        $this->assertSame(['month', 'half', 'year'], BillingPeriods::enabled());
        $this->assertSame(25, BillingPeriods::discount('year'));

        $this->actingAs($this->platformAdmin())->patchJson('/api/v1/admin/settings', ['billing' => ['periods' => ['half' => ['discount' => 95]]]])
            ->assertStatus(422);
    }
}
