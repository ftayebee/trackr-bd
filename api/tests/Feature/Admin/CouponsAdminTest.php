<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use Tests\TestCase;

/** Admin → Coupons: codes that discount a customer's first payment. */
class CouponsAdminTest extends TestCase
{
    private function body(array $extra = []): array
    {
        return [...['code' => 'newyear27', 'type' => 'percent', 'value' => 20, 'new_customers_only' => true, 'active' => true], ...$extra];
    }

    public function test_an_admin_creates_edits_and_lists_coupons(): void
    {
        $this->actingAs($this->platformAdmin());

        $id = $this->postJson('/api/v1/admin/coupons', $this->body(['note' => 'New year', 'max_redemptions' => 100, 'expires_at' => now()->addMonth()->toIso8601String()]))
            ->assertCreated()
            ->assertJsonPath('data.code', 'NEWYEAR27')
            ->assertJsonPath('data.label', '20% off')
            ->assertJsonPath('data.state', 'live')
            ->json('data.id');
        $this->assertSame(1, AuditLog::where('action', 'coupon.created')->count());

        $this->putJson("/api/v1/admin/coupons/{$id}", $this->body(['type' => 'fixed', 'value' => 20000, 'currency' => 'BDT', 'active' => false]))
            ->assertOk()
            ->assertJsonPath('data.label', 'BDT 200.00 off')
            ->assertJsonPath('data.state', 'off');

        $this->getJson('/api/v1/admin/coupons?q=newyear')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.redeemed_count', 0);
    }

    public function test_bad_coupons_are_refused(): void
    {
        $this->actingAs($this->platformAdmin());
        Coupon::create($this->body(['code' => 'TAKEN']));

        $this->postJson('/api/v1/admin/coupons', $this->body(['code' => 'taken']))->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/admin/coupons', $this->body(['code' => 'has space']))->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/admin/coupons', $this->body(['value' => 100]))->assertStatus(422)->assertJsonValidationErrors('value');
        $this->postJson('/api/v1/admin/coupons', $this->body(['type' => 'fixed', 'value' => 5000]))->assertStatus(422)->assertJsonValidationErrors('currency');
        $this->postJson('/api/v1/admin/coupons', $this->body(['starts_at' => '2027-02-01', 'expires_at' => '2027-01-01']))->assertStatus(422)->assertJsonValidationErrors('expires_at');
    }

    public function test_a_coupon_somebody_paid_with_cannot_be_deleted_and_shows_who_used_it(): void
    {
        $this->actingAs($this->platformAdmin());
        [, $ws] = $this->userWithWorkspace();
        $used = Coupon::create($this->body(['code' => 'USED']));
        $unused = Coupon::create($this->body(['code' => 'UNUSED']));
        CouponRedemption::create(['coupon_id' => $used->id, 'workspace_id' => $ws->id, 'gateway' => 'bkash', 'currency' => 'BDT', 'full_minor' => 89900, 'discount_minor' => 18000, 'redeemed_at' => now()]);
        // A checkout that was never paid is not a use.
        CouponRedemption::create(['coupon_id' => $unused->id, 'workspace_id' => $ws->id, 'gateway' => 'bkash', 'currency' => 'BDT', 'full_minor' => 89900, 'discount_minor' => 18000]);

        $this->getJson("/api/v1/admin/coupons/{$used->id}")->assertOk()
            ->assertJsonPath('data.redeemed_count', 1)
            ->assertJsonPath('data.redemptions.0.workspace.id', $ws->id)
            ->assertJsonPath('data.redemptions.0.discount_minor', 18000);
        $this->deleteJson("/api/v1/admin/coupons/{$used->id}")->assertStatus(422)->assertJsonValidationErrors('coupon');
        $this->deleteJson("/api/v1/admin/coupons/{$unused->id}")->assertNoContent();

        $this->assertSame(['USED'], Coupon::pluck('code')->all());
    }

    public function test_customers_cannot_reach_the_coupon_admin(): void
    {
        [$customer] = $this->userWithWorkspace();

        $this->actingAs($customer)->getJson('/api/v1/admin/coupons')->assertForbidden();
        $this->actingAs($customer)->postJson('/api/v1/admin/coupons', $this->body())->assertForbidden();
    }
}
