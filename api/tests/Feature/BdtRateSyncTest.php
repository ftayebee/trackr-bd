<?php

namespace Tests\Feature;

use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BdtRateSyncTest extends TestCase
{
    private const PRIMARY = 'open.er-api.com/*';

    private const FALLBACK = 'cdn.jsdelivr.net/*';

    public function test_rate_syncs_from_the_primary_source(): void
    {
        Http::fake([
            self::PRIMARY => Http::response(['result' => 'success', 'base_code' => 'USD', 'rates' => ['BDT' => 121.8734, 'EUR' => 0.9]]),
            self::FALLBACK => Http::response([], 500),
        ]);

        $this->artisan('billing:bdt-rate')->assertSuccessful();

        $this->assertSame(121.87, (float) Settings::get('billing.bdt_per_usd'));
        $this->assertSame('open.er-api.com', Settings::get('billing.bdt_rate_source'));
        $this->assertNotSame('', Settings::get('billing.bdt_rate_updated_at'));
        Http::assertSentCount(1);
    }

    public function test_falls_back_when_the_primary_source_fails(): void
    {
        Http::fake([
            self::PRIMARY => Http::response('down', 503),
            self::FALLBACK => Http::response(['date' => '2026-12-16', 'usd' => ['bdt' => 122.41, 'eur' => 0.9]]),
        ]);

        $this->artisan('billing:bdt-rate')->assertSuccessful();

        $this->assertSame(122.41, (float) Settings::get('billing.bdt_per_usd'));
        $this->assertSame('currency-api', Settings::get('billing.bdt_rate_source'));
    }

    public function test_keeps_the_old_rate_when_no_source_gives_a_sensible_one(): void
    {
        Settings::put('billing.bdt_per_usd', 120.5);
        Http::fake([
            self::PRIMARY => Http::response(['result' => 'success', 'rates' => ['BDT' => 1.2]]),
            self::FALLBACK => Http::response('nope', 500),
        ]);

        $this->artisan('billing:bdt-rate')->assertFailed();

        $this->assertSame(120.5, (float) Settings::get('billing.bdt_per_usd'));
        $this->assertSame('', Settings::get('billing.bdt_rate_updated_at'));
    }

    public function test_does_nothing_while_automatic_updates_are_off(): void
    {
        Settings::put('billing.bdt_rate_auto', false);
        Settings::put('billing.bdt_per_usd', 118);
        Http::fake();

        $this->artisan('billing:bdt-rate')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(118.0, (float) Settings::get('billing.bdt_per_usd'));
    }

    public function test_admin_sees_when_and_where_the_rate_came_from_but_cannot_write_it(): void
    {
        Http::fake([self::PRIMARY => Http::response(['result' => 'success', 'rates' => ['BDT' => 121.5]])]);
        $this->artisan('billing:bdt-rate')->assertSuccessful();
        $this->actingAs($this->platformAdmin());

        $this->getJson('/api/v1/admin/settings')->assertOk()
            ->assertJsonPath('data.billing.bdt_rate_auto', true)
            ->assertJsonPath('data.billing.bdt_rate_source', 'open.er-api.com');

        $this->patchJson('/api/v1/admin/settings', ['billing' => ['bdt_rate_source' => 'me', 'bdt_rate_auto' => false]])->assertOk();
        $this->assertSame('open.er-api.com', Settings::get('billing.bdt_rate_source'));
        $this->assertFalse(Settings::get('billing.bdt_rate_auto'));
    }
}
