<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\VerifyEmailNotification;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * With verification required, nobody creates a container before verifying their email, whether or not they
 * picked a paid plan at sign-up. The verification email goes out at sign-up, once.
 */
class VerifyBeforeContainersTest extends TestCase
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

    private function workspace(User $user): Workspace
    {
        return $user->workspaces()->firstOrFail();
    }

    public function test_plan_signup_gets_the_verification_email_at_once(): void
    {
        $user = $this->register();

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
        $this->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('user.needs_verification', true)
            ->assertJsonPath('user.intended_plan.plan', 'pro');
    }

    public function test_signup_without_a_plan_gets_the_email_at_once(): void
    {
        $user = $this->register([]);

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
    }

    public function test_plan_signup_cannot_create_a_container_before_verifying(): void
    {
        $user = $this->register();

        $this->postJson("/api/v1/workspaces/{$this->workspace($user)->id}/containers", ['name' => 'shop.com'])
            ->assertForbidden()->assertJsonPath('code', 'email_unverified');
        $this->assertSame(0, Container::count());
    }

    public function test_unverified_signup_without_a_plan_cannot_create_containers(): void
    {
        $user = $this->register([]);

        $this->postJson("/api/v1/workspaces/{$this->workspace($user)->id}/containers", ['name' => 'shop.com'])
            ->assertForbidden()->assertJsonPath('code', 'email_unverified');
    }

    public function test_verifying_lets_a_plan_signup_create_its_container(): void
    {
        $user = $this->register();
        $user->markEmailAsVerified();

        $this->actingAs($user)->postJson("/api/v1/workspaces/{$this->workspace($user)->id}/containers", ['name' => 'shop.com'])->assertCreated();
    }

    public function test_a_container_made_before_this_rule_cannot_go_live_before_verifying_or_paying(): void
    {
        $user = $this->register();
        $container = Container::openIn($this->workspace($user), 'shop.com');

        $this->putJson("/api/v1/containers/{$container->id}/config", ['gtm_config' => self::CONFIG])
            ->assertForbidden()->assertJsonPath('code', 'email_unverified');

        $container->update(['plan_id' => Plan::where('code', 'pro')->value('id')]);

        $this->putJson("/api/v1/containers/{$container->id}/config", ['gtm_config' => self::CONFIG])->assertOk();
    }

    public function test_settling_the_picked_plan_sends_no_second_verification_email(): void
    {
        $user = $this->register();

        $this->deleteJson('/api/v1/me/intended-plan')->assertSuccessful();

        $this->getJson('/api/v1/me')->assertJsonPath('user.intended_plan', null)->assertJsonPath('user.needs_verification', true);
        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
    }
}
