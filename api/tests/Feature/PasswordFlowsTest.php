<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** The password screens as the web app uses them: session cookies, sent from the app's own origin. */
class PasswordFlowsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        // Sanctum's session checks (AuthenticateSession) only run for requests from the app's own origin.
        $this->withHeader('Referer', 'http://localhost:3710/app');
    }

    public function test_changing_the_password_keeps_this_session_signed_in(): void
    {
        User::factory()->create(['email' => 'ada@example.com', 'password' => 'secret-password']);
        $this->postJson('/auth/login', ['email' => 'ada@example.com', 'password' => 'secret-password'])->assertOk();
        $this->getJson('/api/v1/me')->assertOk();

        $this->putJson('/auth/user/password', [
            'current_password' => 'secret-password',
            'password' => 'brand-new-password-42',
            'password_confirmation' => 'brand-new-password-42',
        ])->assertOk();

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.email', 'ada@example.com');
    }

    public function test_a_reset_while_signed_in_says_so_instead_of_redirecting(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'secret-password']);
        $token = Password::broker()->createToken($user);
        $this->postJson('/auth/login', ['email' => 'ada@example.com', 'password' => 'secret-password'])->assertOk();

        $this->postJson('/auth/reset-password', [
            'token' => $token, 'email' => 'ada@example.com',
            'password' => 'brand-new-password-42', 'password_confirmation' => 'brand-new-password-42',
        ])->assertStatus(409)->assertJsonPath('signed_in', true);
    }

    public function test_after_signing_out_the_same_reset_link_works(): void
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'password' => 'secret-password']);
        $token = Password::broker()->createToken($user);
        $this->postJson('/auth/login', ['email' => 'ada@example.com', 'password' => 'secret-password'])->assertOk();
        $this->postJson('/auth/logout')->assertNoContent();

        $this->postJson('/auth/reset-password', [
            'token' => $token, 'email' => 'ada@example.com',
            'password' => 'brand-new-password-42', 'password_confirmation' => 'brand-new-password-42',
        ])->assertOk();

        $this->postJson('/auth/login', ['email' => 'ada@example.com', 'password' => 'brand-new-password-42'])->assertOk();
    }
}
