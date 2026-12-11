<?php

namespace Tests\Feature;

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_registration_creates_a_personal_workspace(): void
    {
        $this->postJson('/auth/register', [
            'name' => 'Grace Hopper',
            'email' => 'Grace@Example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ])->assertCreated();

        $user = User::where('email', 'grace@example.com')->firstOrFail();
        $this->assertSame("Grace's workspace", $user->currentWorkspace->name);
        $this->assertSame('owner', $user->roleIn($user->currentWorkspace)->value);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'grace@example.com')
            ->assertJsonPath('workspaces.0.role', 'owner');
    }

    public function test_api_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_login_and_logout(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'secret-password']);

        $this->postJson('/auth/login', ['email' => 'ada@example.com', 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/auth/login', ['email' => 'ada@example.com', 'password' => 'secret-password'])
            ->assertOk()->assertJson(['two_factor' => false]);
        $this->assertAuthenticatedAs($user);

        $this->postJson('/auth/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_two_factor_enable_confirm_and_challenge(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'secret-password']);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $this->postJson('/auth/user/two-factor-authentication')->assertOk();
        $this->getJson('/auth/user/two-factor-qr-code')->assertOk()->assertJsonStructure(['svg', 'url']);

        $secret = decrypt($user->fresh()->two_factor_secret);
        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $this->postJson('/auth/user/confirmed-two-factor-authentication', ['code' => $code])->assertOk();
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        // Fresh login now requires the second factor.
        $this->postJson('/auth/logout');
        $this->flushSession();
        $this->postJson('/auth/login', ['email' => 'ada@example.com', 'password' => 'secret-password'])
            ->assertOk()->assertJson(['two_factor' => true]);
        $this->assertGuest('web');

        $recovery = $user->fresh()->recoveryCodes()[0];
        $this->postJson('/auth/two-factor-challenge', ['recovery_code' => $recovery])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }
}
