<?php

namespace Tests\Feature\Payments;

use App\Models\Container;
use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Payments\LocalBilling;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** 3-, 6- and 12-month taka plans priced from the monthly price, and the USD switch. */
class BillingPeriodsCheckoutTest extends TestCase
{
    private const BKASH = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    private User $owner;

    private Workspace $ws;

    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        config(['payments.gateways.bkash' => ['sandbox' => true, 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
        config(['payments.gateways.stripe' => ['secret_key' => 'sk_test_x', 'webhook_secret' => 'whsec_x']]);
        Settings::put('payments.bkash.enabled', true);
        Settings::put('payments.stripe.enabled', true);
        [$this->owner, $this->ws] = $this->userWithWorkspace();
        $this->ws->forceFill(['billing_phone' => '01712345678'])->save();
        $this->container = $this->makeContainer($this->ws);
        Http::fake([
            self::BKASH.'/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'tok']),
            self::BKASH.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR1', 'bkashURL' => 'https://bkash.test/pay']),
            'https://api.stripe.com/*' => Http::response(['id' => 'cs_1', 'url' => 'https://stripe.test/pay']),
        ]);
    }

    /** The account's plan endpoints (one plan covers every container in the workspace). */
    private function url(string $path = ''): string
    {
        $path = ['billing' => '', 'checkout' => '/checkout', 'change-plan' => '/change', 'cancel' => '/cancel',
            'resume-subscription' => '/resume', 'payment-method-url' => '/payment-method-url'][ltrim($path, '/')] ?? $path;

        return "/api/v1/workspaces/{$this->container->workspace_id}/plan{$path}";
    }

    public function test_the_price_list_gives_each_period_on_offer_in_whole_taka(): void
    {
        $plans = collect($this->getJson('/api/v1/plans')->assertOk()->json('data'))->keyBy('code');

        $this->assertSame(['month' => 899, 'quarter' => 2562, 'half' => 4855, 'year' => 8954], $plans['pro']['bdt']);

        Settings::put('billing.periods.half.enabled', false);
        $plans = collect($this->getJson('/api/v1/plans')->json('data'))->keyBy('code');
        $this->assertSame(['month' => 899, 'quarter' => 2562, 'year' => 8954], $plans['pro']['bdt']);
    }

    public function test_the_platform_facts_say_whether_usd_is_offered_and_which_periods(): void
    {
        Settings::put('billing.usd_enabled', false);
        Settings::put('billing.periods.quarter.enabled', false);

        $this->getJson('/api/v1/platform')->assertOk()
            ->assertJsonPath('billing.usd', false)
            ->assertJsonPath('billing.periods', [
                ['interval' => 'month', 'months' => 1, 'discount' => 0],
                ['interval' => 'half', 'months' => 6, 'discount' => 10],
                ['interval' => 'year', 'months' => 12, 'discount' => 17],
            ]);
    }

    public function test_with_usd_off_the_picker_lists_only_taka_payment_methods(): void
    {
        $this->assertSame(['paddle', 'stripe', 'bkash'], array_column($this->actingAs($this->owner)->getJson($this->url('billing'))->json('gateways'), 'key'));

        Settings::put('billing.usd_enabled', false);
        $res = $this->getJson($this->url('billing'))->assertOk();

        $this->assertSame(['bkash'], array_column($res->json('gateways'), 'key'));
        $pro = collect($res->json('available'))->firstWhere('code', 'pro');
        $this->assertSame(['month' => 89900, 'quarter' => 256200, 'half' => 485500, 'year' => 895400], $pro['bdt']);
    }

    public function test_a_three_month_taka_checkout_bills_three_months_less_the_discount(): void
    {
        $this->actingAs($this->owner)->postJson($this->url('checkout'), ['plan' => 'pro', 'interval' => 'quarter', 'gateway' => 'bkash'])
            ->assertOk()->assertJsonPath('redirect_url', 'https://bkash.test/pay');

        $invoice = GatewayInvoice::sole();
        $this->assertSame('quarter', $invoice->interval);
        $this->assertSame(256200, $invoice->amount_minor);
        $this->assertSame(3, (int) round($invoice->period_start->diffInMonths($invoice->period_end)));
    }

    public function test_a_switched_off_period_cannot_be_bought(): void
    {
        Settings::put('billing.periods.half.enabled', false);

        $this->actingAs($this->owner)->postJson($this->url('checkout'), ['plan' => 'pro', 'interval' => 'half', 'gateway' => 'bkash'])
            ->assertStatus(422)->assertJsonValidationErrors('interval');
    }

    public function test_usd_is_monthly_or_yearly_only(): void
    {
        $this->actingAs($this->owner)->postJson($this->url('checkout'), ['plan' => 'pro', 'interval' => 'quarter', 'gateway' => 'stripe'])
            ->assertStatus(422)->assertJsonValidationErrors('interval');
        $this->postJson($this->url('checkout'), ['plan' => 'pro', 'interval' => 'quarter', 'gateway' => 'paddle'])
            ->assertStatus(422);
    }

    public function test_with_usd_off_a_usd_checkout_is_refused(): void
    {
        Settings::put('billing.usd_enabled', false);

        $this->actingAs($this->owner)->postJson($this->url('checkout'), ['plan' => 'pro', 'interval' => 'month', 'gateway' => 'stripe'])
            ->assertStatus(422)->assertJsonValidationErrors('gateway');
        $this->postJson($this->url('checkout'), ['plan' => 'pro', 'interval' => 'month', 'gateway' => 'paddle'])
            ->assertStatus(422)->assertJsonValidationErrors('gateway');
    }

    public function test_a_taka_plan_can_move_to_a_six_month_period_at_renewal(): void
    {
        $sub = $this->takaSubscription('month');

        $this->actingAs($this->owner)->postJson($this->url('change-plan'), ['plan' => 'pro', 'interval' => 'half'])->assertOk();

        $this->assertSame('half', $sub->refresh()->scheduled_interval);
    }

    public function test_a_period_switched_off_after_purchase_still_renews_for_its_length(): void
    {
        $sub = $this->takaSubscription('half');
        Settings::put('billing.periods.half.enabled', false);
        $sub->update(['current_period_end' => now()->addDays(3)]);

        $invoice = app(LocalBilling::class)->issueRenewal($sub->refresh());

        $this->assertNotNull($invoice);
        $this->assertSame('half', $invoice->interval);
        $this->assertSame(485500, $invoice->amount_minor);
        $this->assertSame(6, (int) round($invoice->period_start->diffInMonths($invoice->period_end)));
    }

    public function test_a_period_starting_on_the_31st_ends_on_the_last_day_of_a_short_month(): void
    {
        $sub = $this->takaSubscription('quarter');
        $sub->update(['current_period_end' => now()->addDays(3)->setDate(2027, 8, 31)]);
        $this->travelTo('2027-08-29 10:00');

        $invoice = app(LocalBilling::class)->issueRenewal($sub->refresh());

        $this->assertSame('2027-11-30', $invoice->period_end->toDateString());
    }

    public function test_a_monthly_price_in_poisha_is_charged_exactly_not_rounded_to_whole_taka(): void
    {
        $pro = Plan::where('code', 'pro')->first();
        $pro->update(['price_bdt_month' => 99950]);

        $this->assertSame(99950, $pro->refresh()->bdtPrice('month'));
    }

    public function test_sign_up_remembers_a_longer_period_and_takes_usd_as_taka_when_usd_is_off(): void
    {
        Settings::put('billing.usd_enabled', false);

        $this->register('q@example.test', ['plan' => 'pro', 'interval' => 'quarter', 'currency' => 'BDT']);
        $this->assertSame(['plan' => 'pro', 'interval' => 'quarter', 'currency' => 'BDT'], User::where('email', 'q@example.test')->first()->intended_plan);

        $this->register('u@example.test', ['plan' => 'pro', 'interval' => 'year', 'currency' => 'USD']);
        $this->assertSame(['plan' => 'pro', 'interval' => 'year', 'currency' => 'BDT'], User::where('email', 'u@example.test')->first()->intended_plan);
    }

    public function test_sign_up_with_usd_and_a_three_month_period_falls_back_to_monthly(): void
    {
        $this->register('m@example.test', ['plan' => 'pro', 'interval' => 'quarter', 'currency' => 'USD']);

        $this->assertSame(['plan' => 'pro', 'interval' => 'month', 'currency' => 'USD'], User::where('email', 'm@example.test')->first()->intended_plan);
    }

    private function register(string $email, array $intent): void
    {
        auth()->guard('web')->logout();
        $this->postJson('/auth/register', [
            'name' => 'New Person', 'email' => $email,
            'password' => 'secret-password-1', 'password_confirmation' => 'secret-password-1', ...$intent,
        ])->assertSuccessful();
    }

    private function takaSubscription(string $interval): GatewaySubscription
    {
        $pro = Plan::where('code', 'pro')->first();
        $this->container->forceFill(['plan_id' => $pro->id])->save();

        return GatewaySubscription::create([
            'container_id' => $this->container->id, 'workspace_id' => $this->ws->id, 'plan_id' => $pro->id, 'interval' => $interval,
            'gateway' => 'bkash', 'currency' => 'BDT', 'amount_minor' => $pro->bdtPrice($interval), 'status' => 'active',
            'current_period_start' => now()->subDays(10), 'current_period_end' => now()->addDays(20),
        ]);
    }
}
