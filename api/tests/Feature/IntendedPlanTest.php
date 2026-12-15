<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use Tests\TestCase;

class IntendedPlanTest extends TestCase
{
    private function register(array $extra = [], string $email = 'grace@example.com'): User
    {
        $this->postJson('/auth/register', [
            'name' => 'Grace Hopper',
            'email' => $email,
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
            ...$extra,
        ])->assertCreated();

        return User::where('email', $email)->firstOrFail();
    }

    public function test_registering_with_a_paid_plan_remembers_it(): void
    {
        $this->register(['plan' => 'pro', 'interval' => 'year', 'currency' => 'BDT']);

        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('user.intended_plan', ['plan' => 'pro', 'interval' => 'year', 'currency' => 'BDT']);
    }

    public function test_free_unknown_or_malformed_choices_are_ignored(): void
    {
        $cases = [
            ['plan' => 'free'],
            ['plan' => 'nope'],
            ['plan' => 'pro', 'interval' => 'week'],
            ['plan' => 'pro', 'currency' => 'EUR'],
            ['plan' => ['pro']],
        ];
        foreach ($cases as $i => $extra) {
            $user = $this->register($extra, "case{$i}@example.com");
            $this->assertNull($user->intended_plan, json_encode($extra));
            auth()->guard('web')->logout();
        }
    }

    public function test_hidden_or_retired_plans_are_ignored(): void
    {
        Plan::where('code', 'business')->update(['public' => false]);
        Plan::where('code', 'plus')->update(['retired_at' => now()]);

        $this->assertNull($this->register(['plan' => 'business'], 'a@example.com')->intended_plan);
        auth()->guard('web')->logout();
        $this->assertNull($this->register(['plan' => 'plus'], 'b@example.com')->intended_plan);
    }

    public function test_missing_interval_or_currency_default_to_month_and_bdt(): void
    {
        $this->assertSame(['plan' => 'plus', 'interval' => 'month', 'currency' => 'BDT'], $this->register(['plan' => 'plus'])->intended_plan);
    }

    public function test_registering_without_a_plan_stores_nothing(): void
    {
        $this->register();

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.intended_plan', null);
    }

    public function test_reminder_ends_once_a_container_is_on_a_paid_plan(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $user->forceFill(['intended_plan' => ['plan' => 'pro', 'interval' => 'month', 'currency' => 'BDT']])->save();
        $container = $this->makeContainer($workspace);

        $this->actingAs($user)->getJson('/api/v1/me')->assertJsonPath('user.intended_plan.plan', 'pro');

        $container->update(['plan_id' => Plan::where('code', 'pro')->value('id')]);
        $this->actingAs($user)->getJson('/api/v1/me')->assertJsonPath('user.intended_plan', null);
    }

    public function test_paying_ends_the_reminder_for_good(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $user->forceFill(['intended_plan' => ['plan' => 'pro', 'interval' => 'month', 'currency' => 'BDT']])->save();
        $container = $this->makeContainer($workspace, plan: 'pro');

        $this->actingAs($user)->getJson('/api/v1/me')->assertJsonPath('user.intended_plan', null);

        // Months later the plan ends and the container is back on Free: no "finish paying" again.
        $container->update(['plan_id' => Plan::where('code', 'free')->value('id')]);
        $this->actingAs($user)->getJson('/api/v1/me')->assertJsonPath('user.intended_plan', null);
        $this->assertNull($user->fresh()->intended_plan);
    }

    public function test_stay_on_free_clears_it(): void
    {
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['intended_plan' => ['plan' => 'pro', 'interval' => 'month', 'currency' => 'BDT']])->save();

        $this->actingAs($user)->deleteJson('/api/v1/me/intended-plan')->assertNoContent();
        $this->assertNull($user->fresh()->intended_plan);
    }
}
