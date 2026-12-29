<?php

namespace Tests\Feature\FollowUps;

use App\Models\Container;
use App\Models\User;
use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRunner;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Rules\AwaitingConfig;
use App\Services\FollowUps\Rules\Away;
use App\Services\FollowUps\Rules\NoContainer;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SetupRulesTest extends TestCase
{
    /** @return list<Due> */
    private function due(string $rule): array
    {
        return [...app($rule)->due(now())];
    }

    /** @return list<string> */
    private function keys(string $rule): array
    {
        return array_map(fn (Due $due) => $due->key, $this->due($rule));
    }

    private function after(User|Container $model, int $days, int $hours = 1): void
    {
        $this->travelTo($model->created_at->copy()->addDays($days)->addHours($hours));
    }

    /** Change a container without telling the gateway. */
    private function set(Container $container, array $attributes): void
    {
        DB::table('containers')->where('id', $container->id)->update($attributes);
    }

    public function test_the_setup_rules_are_registered(): void
    {
        $this->assertContains(NoContainer::class, FollowUpRunner::RULES);
        $this->assertContains(AwaitingConfig::class, FollowUpRunner::RULES);
        $this->assertContains(Away::class, FollowUpRunner::RULES);
    }

    public function test_no_container_reminders_go_out_on_days_1_and_4(): void
    {
        [$user] = $this->userWithWorkspace();

        $this->after($user, 0, 12);
        $this->assertSame([], $this->due(NoContainer::class));

        $this->after($user, 1);
        [$first] = $this->due(NoContainer::class);
        $this->assertTrue($first->user->is($user));
        $this->assertSame(['no_container_1', '', ['email'], false], [$first->key, $first->scope, $first->channels, $first->urgent]);
        $this->assertSame(Links::app('/containers/new'), $first->params['url']);

        $this->after($user, 3, 2);
        $this->assertSame([], $this->due(NoContainer::class));

        $this->after($user, 4);
        $this->assertSame(['no_container_4'], $this->keys(NoContainer::class));

        $this->after($user, 10);
        $this->assertSame([], $this->due(NoContainer::class));
    }

    public function test_no_container_counts_from_the_day_the_email_was_confirmed(): void
    {
        Settings::set(['signup.require_verification' => true], $this->platformAdmin());
        [$user] = $this->userWithWorkspace();
        $user->forceFill(['email_verified_at' => null])->save();

        $this->after($user, 1);
        $this->assertSame([], $this->due(NoContainer::class));

        $this->after($user, 5);
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->assertSame([], $this->due(NoContainer::class));

        $this->after($user, 6, 2);
        $this->assertSame(['no_container_1'], $this->keys(NoContainer::class));
    }

    public function test_no_container_stops_once_a_container_exists_even_a_deleted_one(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);

        $this->after($user, 1);
        $this->assertSame([], $this->due(NoContainer::class));

        $this->set($container, ['deleted_at' => now()]);
        $this->assertSame([], $this->due(NoContainer::class));
    }

    public function test_awaiting_config_reminders_go_out_on_days_1_and_3_for_each_container(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $this->set($container, ['name' => 'Shop']);

        $this->after($container, 0, 12);
        $this->assertSame([], $this->due(AwaitingConfig::class));

        $this->after($container, 1);
        [$first] = $this->due(AwaitingConfig::class);
        $this->assertTrue($first->user->is($user));
        $this->assertSame(['awaiting_config_1', "container:{$container->id}", ['email']], [$first->key, $first->scope, $first->channels]);
        $this->assertSame(['container' => 'Shop', 'url' => Links::app("/containers/{$container->id}")], $first->params);

        $this->after($container, 3);
        $this->assertSame(['awaiting_config_3'], $this->keys(AwaitingConfig::class));

        $this->after($container, 8);
        $this->assertSame([], $this->due(AwaitingConfig::class));
    }

    public function test_awaiting_config_stops_once_the_config_is_pasted(): void
    {
        [, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $this->after($container, 1);
        $this->assertCount(1, $this->due(AwaitingConfig::class));

        $this->set($container, ['status' => 'running']);

        $this->assertSame([], $this->due(AwaitingConfig::class));
    }

    public function test_away_is_due_three_days_after_the_last_visit_while_no_data_has_arrived(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $this->set($container, ['status' => 'running']);
        $user->forceFill(['last_seen_at' => $user->created_at->copy()->addDay()])->save();

        $this->after($user, 3);
        $this->assertSame([], $this->due(Away::class));

        $this->after($user, 4);
        [$away] = $this->due(Away::class);
        $this->assertTrue($away->user->is($user));
        $this->assertSame(['away_3', '', ['email'], Links::app()], [$away->key, $away->scope, $away->channels, $away->params['url']]);

        $this->after($user, 8);
        $this->assertSame([], $this->due(Away::class));
    }

    public function test_away_counts_from_the_last_sign_in_when_the_dashboard_was_never_seen(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $this->set($this->makeContainer($workspace), ['status' => 'running']);
        $user->forceFill(['last_login_at' => $user->created_at->copy()->addDays(2)])->save();

        $this->after($user, 3);
        $this->assertSame([], $this->due(Away::class));

        $this->after($user, 5);
        $this->assertSame(['away_3'], $this->keys(Away::class));
    }

    public function test_away_stops_once_a_container_has_received_a_request(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $this->set($container, ['status' => 'running']);
        $this->after($user, 3);
        $this->assertCount(1, $this->due(Away::class));

        $this->set($container, ['first_request_at' => now()]);

        $this->assertSame([], $this->due(Away::class));
    }

    public function test_away_leaves_the_earlier_setup_steps_to_their_own_reminders(): void
    {
        [$without] = $this->userWithWorkspace();
        [, $workspace] = $this->userWithWorkspace('Grace Hopper');
        $this->makeContainer($workspace);

        $this->after($without, 3);

        $this->assertSame([], $this->due(Away::class));
    }

    public function test_an_unverified_owner_only_gets_the_verification_reminders(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        Settings::set(['signup.require_verification' => true], $this->platformAdmin());
        $user->forceFill(['email_verified_at' => null])->save();

        $this->after($container, 1);
        $this->assertSame([], $this->due(AwaitingConfig::class));

        $this->set($container, ['status' => 'running']);
        $this->after($user, 3);
        $this->assertSame([], $this->due(Away::class));
    }

    public function test_a_suspended_workspace_gets_no_setup_nudges(): void
    {
        [$bare, $bareWorkspace] = $this->userWithWorkspace();
        [, $waiting] = $this->userWithWorkspace('Grace Hopper');
        $this->makeContainer($waiting);
        [, $quiet] = $this->userWithWorkspace('Alan Turing');
        $this->set($this->makeContainer($quiet), ['status' => 'running']);
        foreach ([$bareWorkspace, $waiting, $quiet] as $workspace) {
            $workspace->forceFill(['suspended_at' => now()])->save();
        }

        $this->after($bare, 1);
        $this->assertSame([], $this->due(NoContainer::class));
        $this->assertSame([], $this->due(AwaitingConfig::class));

        $this->after($bare, 3);
        $this->assertSame([], $this->due(Away::class));
    }
}
