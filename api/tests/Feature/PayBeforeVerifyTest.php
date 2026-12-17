<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * With verification required, someone who signs up with a paid plan pays first and verifies after:
 * they may create their first container straight away and pay for it, and the verification email
 * waits until the plan is paid for (or they choose to stay on Free).
 */
class PayBeforeVerifyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Settings::put('signup.require_verification', true);
        Notification::fake();
    }

    private function register(array $extra = ['plan' => 'pro', 'interval' => 'month', 'currency' => 'BDT']): User
    {
        $this->postJson('/auth/register', [
            'name' => 'Grace Hopper', 'email' => 'grace@example.com',
            'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery', ...$extra,
        ])->assertCreated();

        return User::where('email', 'grace@example.com')->firstOrFail();
    }

    private function workspaceId(User $user): string
    {
        return $user->workspaces()->value('workspaces.id');
    }

    public function test_plan_signup_waits_with_the_verification_email(): void
    {
        $user = $this->register();

        Notification::assertNotSentTo($user, VerifyEmailNotification::class);
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('user.needs_verification', true)
            ->assertJsonPath('user.intended_plan.plan', 'pro');
    }

    public function test_signup_without_a_plan_still_gets_the_email_at_once(): void
    {
        $user = $this->register([]);

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
    }

    public function test_plan_signup_can_create_its_first_container_before_verifying(): void
    {
        $user = $this->register();
        $ws = $this->workspaceId($user);

        $this->postJson("/api/v1/workspaces/{$ws}/containers", ['name' => 'shop.com'])->assertCreated();
        $this->postJson("/api/v1/workspaces/{$ws}/containers", ['name' => 'second'])
            ->assertForbidden()->assertJsonPath('code', 'email_unverified');
    }

    public function test_unverified_signup_without_a_plan_still_cannot_create_containers(): void
    {
        $user = $this->register([]);

        $this->postJson("/api/v1/workspaces/{$this->workspaceId($user)}/containers", ['name' => 'shop.com'])
            ->assertForbidden()->assertJsonPath('code', 'email_unverified');
    }

    public function test_an_unpaid_container_cannot_go_live_before_verifying(): void
    {
        $user = $this->register();
        $ws = $this->workspaceId($user);

        $this->postJson("/api/v1/workspaces/{$ws}/containers", ['name' => 'shop.com', 'gtm_config' => self::CONFIG])
            ->assertForbidden()->assertJsonPath('code', 'email_unverified');
        $id = $this->postJson("/api/v1/workspaces/{$ws}/containers", ['name' => 'shop.com'])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/containers/{$id}/config", ['gtm_config' => self::CONFIG])
            ->assertForbidden()->assertJsonPath('code', 'email_unverified');
    }

    public function test_paying_sends_the_verification_email_once_and_lets_the_container_go_live(): void
    {
        $user = $this->register();
        $id = $this->postJson("/api/v1/workspaces/{$this->workspaceId($user)}/containers", ['name' => 'shop.com'])->json('data.id');

        Container::query()->latest('id')->first()->update(['plan_id' => Plan::where('code', 'pro')->value('id')]);

        $this->getJson('/api/v1/me')->assertJsonPath('user.intended_plan', null)->assertJsonPath('user.needs_verification', true);
        $this->getJson('/api/v1/me');
        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
        $this->putJson("/api/v1/containers/{$id}/config", ['gtm_config' => self::CONFIG])->assertOk();
    }

    public function test_staying_on_free_sends_the_verification_email(): void
    {
        $user = $this->register();

        $this->deleteJson('/api/v1/me/intended-plan')->assertSuccessful();

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
    }
}
