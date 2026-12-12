<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MakeAdminCommandTest extends TestCase
{
    public function test_creates_an_admin_with_a_workspace_and_the_typed_password(): void
    {
        $this->artisan('admin:make', ['email' => 'New.Admin@Example.test', '--name' => 'New Admin'])
            ->expectsQuestion('Password for new.admin@example.test', 'a-long-test-password-1')
            ->expectsQuestion('Type it again', 'a-long-test-password-1')
            ->assertSuccessful();

        $user = User::where('email', 'new.admin@example.test')->sole();
        $this->assertTrue((bool) $user->is_admin);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('a-long-test-password-1', $user->password));
        $this->assertNotNull($user->current_workspace_id);
        $this->assertSame(1, $user->workspaces()->count());
    }

    public function test_promotes_an_existing_user_and_resets_their_password(): void
    {
        [$user] = $this->userWithWorkspace();

        $this->artisan('admin:make', ['email' => $user->email])
            ->expectsQuestion("Password for {$user->email}", 'another-long-password-2')
            ->expectsQuestion('Type it again', 'another-long-password-2')
            ->assertSuccessful();

        $user->refresh();
        $this->assertTrue((bool) $user->is_admin);
        $this->assertTrue(Hash::check('another-long-password-2', $user->password));
        $this->assertSame(1, $user->workspaces()->count());
    }

    public function test_mismatched_passwords_change_nothing(): void
    {
        $this->artisan('admin:make', ['email' => 'x@example.test'])
            ->expectsQuestion('Password for x@example.test', 'a-long-test-password-1')
            ->expectsQuestion('Type it again', 'something-else-entirely')
            ->assertFailed();

        $this->assertNull(User::where('email', 'x@example.test')->first());
    }
}
