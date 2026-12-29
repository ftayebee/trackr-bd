<?php

namespace Tests\Feature\FollowUps;

use App\Models\User;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\Rules\EmailUnverified;
use App\Support\Settings;
use Tests\TestCase;

class EmailUnverifiedRuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Settings::set(['signup.require_verification' => true], $this->platformAdmin());
    }

    private function unverifiedOwner(): User
    {
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => null])->save();

        return $user->fresh();
    }

    /** @return list<Due> */
    private function due(): array
    {
        return [...app(EmailUnverified::class)->due(now())];
    }

    public function test_reminders_go_out_on_days_1_3_and_7(): void
    {
        $user = $this->unverifiedOwner();

        $this->travel(12)->hours();
        $this->assertSame([], $this->due());

        $this->travelTo($user->created_at->copy()->addDay()->addHour());
        [$first] = $this->due();
        $this->assertTrue($first->user->is($user));
        $this->assertSame(['unverified_1', ['email'], ''], [$first->key, $first->channels, $first->scope]);
        $this->assertSame(rtrim(config('platform.frontend_url'), '/').'/app', $first->params['url']);
        $this->assertFalse($first->urgent);

        $this->travelTo($user->created_at->copy()->addDays(3)->addHour());
        [$third] = $this->due();
        $this->assertSame(['unverified_3', ['email', 'sms']], [$third->key, $third->channels]);

        $this->travelTo($user->created_at->copy()->addDays(5)->addHours(2));
        $this->assertSame([], $this->due());

        $this->travelTo($user->created_at->copy()->addDays(7)->addHour());
        $this->assertSame('unverified_7', $this->due()[0]->key);
    }

    public function test_a_late_step_is_skipped(): void
    {
        $user = $this->unverifiedOwner();

        // Switched on long after sign-up: the backlog is not mailed.
        $this->travelTo($user->created_at->copy()->addDays(10));
        $this->assertSame([], $this->due());
    }

    public function test_it_stops_once_verified_or_when_verification_is_not_required(): void
    {
        $user = $this->unverifiedOwner();
        $this->travelTo($user->created_at->copy()->addDay()->addHour());
        $this->assertCount(1, $this->due());

        Settings::set(['signup.require_verification' => false], $this->platformAdmin());
        $this->assertSame([], $this->due());

        Settings::set(['signup.require_verification' => true], $this->platformAdmin());
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->assertSame([], $this->due());
    }

    public function test_admins_disabled_users_and_people_without_a_workspace_are_left_alone(): void
    {
        $admin = $this->unverifiedOwner();
        $admin->forceFill(['is_admin' => true])->save();
        $disabled = $this->unverifiedOwner();
        $disabled->forceFill(['disabled_at' => now()])->save();
        User::factory()->unverified()->create();
        $closed = $this->unverifiedOwner();
        $closed->workspaces()->first()->delete();

        $this->travel(25)->hours();

        $this->assertSame([], $this->due());
    }
}
