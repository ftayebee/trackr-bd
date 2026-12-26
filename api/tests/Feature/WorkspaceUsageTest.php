<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\Container;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class WorkspaceUsageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-15 12:30:00', 'UTC'));
    }

    /** @return array{User, Workspace, Container} */
    private function workspaceWithContainer(): array
    {
        [$user, $workspace] = $this->userWithWorkspace();

        return [$user, $workspace, $this->makeContainer($workspace)];
    }

    private function requests(Container $container, string $hour, int $requests): void
    {
        DB::table('usage_hourly')->insert(['container_id' => $container->id, 'hour' => $hour, 'requests' => $requests]);
    }

    private function events(Container $container, string $hour, string $event, int $count): void
    {
        DB::table('usage_events_hourly')->insert(['container_id' => $container->id, 'hour' => $hour, 'event' => $event, 'count' => $count]);
    }

    private function countedSince(Container $container, string $hour): void
    {
        $container->forceFill(['first_event_at' => $hour])->save();
    }

    private function usage(User $user, Workspace $workspace, string $query = ''): TestResponse
    {
        return $this->actingAs($user)->getJson("/api/v1/workspaces/{$workspace->id}/usage{$query}");
    }

    public function test_a_member_gets_zero_filled_series_for_a_workspace_with_no_traffic(): void
    {
        [, $workspace] = $this->workspaceWithContainer();
        $viewer = User::factory()->create();
        $workspace->addMember($viewer, WorkspaceRole::Viewer);

        $res = $this->usage($viewer, $workspace)->assertOk();

        $res->assertJsonPath('data.days', 30)
            ->assertJsonPath('data.from', '2027-02-14')
            ->assertJsonPath('data.to', '2027-03-15')
            ->assertJsonCount(30, 'data.requests')
            ->assertJsonPath('data.requests.0', ['date' => '2027-02-14', 'count' => 0])
            ->assertJsonPath('data.requests.29', ['date' => '2027-03-15', 'count' => 0])
            ->assertJsonPath('data.requests_total', 0)
            ->assertJsonPath('data.events', [])
            ->assertJsonPath('data.events_total', 0)
            ->assertJsonCount(30, 'data.purchases')
            ->assertJsonPath('data.purchases_total', 0)
            ->assertJsonPath('data.events_since', null);
    }

    public function test_requests_events_and_purchases_are_summed_per_day_across_containers(): void
    {
        [$user, $workspace, $first] = $this->workspaceWithContainer();
        $second = $this->makeContainer($workspace);
        [, , $foreign] = $this->workspaceWithContainer();

        // The range of 7 days is 2027-03-09 to 2027-03-15, in UTC.
        $this->requests($first, '2027-03-08 23:00:00', 1000);
        $this->requests($first, '2027-03-09 00:00:00', 5);
        $this->requests($first, '2027-03-15 01:00:00', 10);
        $this->requests($second, '2027-03-15 12:00:00', 20);
        $this->requests($foreign, '2027-03-15 12:00:00', 500);

        $this->events($first, '2027-03-01 08:00:00', 'page_view', 900);
        $this->events($first, '2027-03-09 00:00:00', 'purchase', 2);
        $this->events($first, '2027-03-15 01:00:00', 'page_view', 7);
        $this->events($first, '2027-03-15 01:00:00', 'purchase', 1);
        $this->events($second, '2027-03-15 12:00:00', 'purchase', 3);
        $this->events($second, '2027-03-15 12:00:00', 'Purchase', 4);
        $this->events($foreign, '2027-02-01 00:00:00', 'purchase', 500);
        $this->countedSince($first, '2027-03-01 08:00:00');
        $this->countedSince($second, '2027-03-15 12:00:00');
        $this->countedSince($foreign, '2027-02-01 00:00:00');

        $res = $this->usage($user, $workspace, '?days=7')->assertOk();

        $res->assertJsonCount(7, 'data.requests')
            ->assertJsonPath('data.requests.0', ['date' => '2027-03-09', 'count' => 5])
            ->assertJsonPath('data.requests.1', ['date' => '2027-03-10', 'count' => 0])
            ->assertJsonPath('data.requests.6', ['date' => '2027-03-15', 'count' => 30])
            ->assertJsonPath('data.requests_total', 35)
            ->assertJsonPath('data.events', [
                ['name' => 'page_view', 'count' => 7],
                ['name' => 'purchase', 'count' => 6],
                ['name' => 'Purchase', 'count' => 4],
            ])
            ->assertJsonPath('data.events_total', 17)
            ->assertJsonPath('data.purchases.0', ['date' => '2027-03-09', 'count' => 2])
            ->assertJsonPath('data.purchases.6', ['date' => '2027-03-15', 'count' => 4])
            ->assertJsonPath('data.purchases_total', 6)
            ->assertJsonPath('data.events_since', '2027-03-01T08:00:00Z');
    }

    public function test_the_container_filter_narrows_every_series(): void
    {
        [$user, $workspace, $first] = $this->workspaceWithContainer();
        $second = $this->makeContainer($workspace);
        $this->requests($first, '2027-03-15 01:00:00', 10);
        $this->requests($second, '2027-03-15 01:00:00', 20);
        $this->events($first, '2027-03-15 01:00:00', 'purchase', 1);
        $this->events($second, '2027-03-15 01:00:00', 'purchase', 3);
        $this->events($second, '2027-03-15 01:00:00', 'page_view', 9);

        $res = $this->usage($user, $workspace, "?container={$first->id}")->assertOk();

        $res->assertJsonPath('data.requests_total', 10)
            ->assertJsonPath('data.requests.29.count', 10)
            ->assertJsonPath('data.events', [['name' => 'purchase', 'count' => 1]])
            ->assertJsonPath('data.events_total', 1)
            ->assertJsonPath('data.purchases.29.count', 1)
            ->assertJsonPath('data.purchases_total', 1);
    }

    public function test_events_since_is_the_first_event_of_the_containers_in_scope_not_the_oldest_row_kept(): void
    {
        [$user, $workspace, $first] = $this->workspaceWithContainer();
        $second = $this->makeContainer($workspace);
        $quiet = $this->makeContainer($workspace);
        $this->countedSince($first, '2026-06-01 08:00:00');
        $this->countedSince($second, '2027-01-20 10:00:00');
        $this->events($first, '2027-03-15 01:00:00', 'page_view', 1);

        $this->usage($user, $workspace)->assertOk()->assertJsonPath('data.events_since', '2026-06-01T08:00:00Z');
        $this->usage($user, $workspace, "?container={$second->id}")->assertOk()->assertJsonPath('data.events_since', '2027-01-20T10:00:00Z');
        $this->usage($user, $workspace, "?container={$quiet->id}")->assertOk()->assertJsonPath('data.events_since', null);
    }

    public function test_a_deleted_container_is_left_out_and_cannot_be_filtered_by(): void
    {
        [$user, $workspace, $kept] = $this->workspaceWithContainer();
        $deleted = $this->makeContainer($workspace);
        foreach ([[$kept, 2], [$deleted, 50]] as [$container, $count]) {
            $this->requests($container, '2027-03-15 01:00:00', $count);
            $this->events($container, '2027-03-15 01:00:00', 'purchase', $count);
        }
        $this->countedSince($kept, '2027-03-15 01:00:00');
        $this->countedSince($deleted, '2027-01-01 00:00:00');
        $deleted->deleteQuietly();
        $this->assertSoftDeleted($deleted);

        $this->usage($user, $workspace)->assertOk()
            ->assertJsonPath('data.requests_total', 2)
            ->assertJsonPath('data.events_total', 2)
            ->assertJsonPath('data.purchases_total', 2)
            ->assertJsonPath('data.events_since', '2027-03-15T01:00:00Z');
        $this->usage($user, $workspace, "?container={$deleted->id}")->assertNotFound();
    }

    public function test_returns_429_after_60_requests_in_a_minute(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        foreach (range(1, 60) as $_) {
            $this->usage($user, $workspace)->assertOk();
        }

        $this->usage($user, $workspace)->assertTooManyRequests();
    }

    public function test_loading_the_charts_does_not_use_up_the_plan_change_limit(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        foreach (range(1, 12) as $_) {
            $this->usage($user, $workspace)->assertOk();
        }

        $this->assertNotSame(429, $this->postJson("/api/v1/workspaces/{$workspace->id}/plan/change")->status());
    }

    public function test_more_than_eight_event_names_fold_into_other(): void
    {
        [$user, $workspace, $container] = $this->workspaceWithContainer();
        foreach (['a' => 100, 'b' => 90, 'c' => 80, 'd' => 70, 'e' => 60, 'f' => 50, 'g' => 40, '404' => 30, 'i' => 20, 'j' => 10] as $name => $count) {
            $this->events($container, '2027-03-15 01:00:00', (string) $name, $count);
        }

        $res = $this->usage($user, $workspace)->assertOk();

        $res->assertJsonCount(9, 'data.events')
            ->assertJsonPath('data.events.0', ['name' => 'a', 'count' => 100])
            ->assertJsonPath('data.events.7', ['name' => '404', 'count' => 30])
            ->assertJsonPath('data.events.8', ['name' => '(other)', 'count' => 30])
            ->assertJsonPath('data.events_total', 550);
    }

    public function test_a_stored_other_row_is_merged_with_the_folded_remainder(): void
    {
        [$user, $workspace, $container] = $this->workspaceWithContainer();
        foreach (['(other)' => 100, 'a' => 90, 'b' => 80, 'c' => 70, 'd' => 60, 'e' => 50, 'f' => 40, 'g' => 30, 'h' => 20] as $name => $count) {
            $this->events($container, '2027-03-15 01:00:00', $name, $count);
        }

        $res = $this->usage($user, $workspace)->assertOk();

        $res->assertJsonCount(8, 'data.events')
            ->assertJsonPath('data.events.0', ['name' => 'a', 'count' => 90])
            ->assertJsonPath('data.events.6', ['name' => 'g', 'count' => 30])
            ->assertJsonPath('data.events.7', ['name' => '(other)', 'count' => 120])
            ->assertJsonPath('data.events_total', 540);
    }

    #[TestWith(['7', 7])]
    #[TestWith(['30', 30])]
    #[TestWith(['90', 90])]
    #[TestWith(['14', null])]
    #[TestWith(['0', null])]
    #[TestWith(['week', null])]
    public function test_days_must_be_7_30_or_90(string $days, ?int $entries): void
    {
        [$user, $workspace] = $this->userWithWorkspace();

        $res = $this->usage($user, $workspace, "?days={$days}");

        if ($entries === null) {
            $res->assertUnprocessable()->assertJsonValidationErrors('days');
        } else {
            $res->assertOk()->assertJsonCount($entries, 'data.requests')->assertJsonCount($entries, 'data.purchases');
        }
    }

    public function test_another_workspaces_container_is_not_found(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        [, , $foreign] = $this->workspaceWithContainer();
        $this->requests($foreign, '2027-03-15 01:00:00', 10);

        $this->usage($user, $workspace, "?container={$foreign->id}")->assertNotFound()->assertJsonMissingPath('data');
        $this->usage($user, $workspace, '?container=not-an-id')->assertNotFound();
    }

    public function test_a_non_member_is_forbidden(): void
    {
        [, $workspace] = $this->userWithWorkspace();
        [$stranger] = $this->userWithWorkspace('Eve');

        $this->getJson("/api/v1/workspaces/{$workspace->id}/usage")->assertUnauthorized();
        $this->usage($stranger, $workspace)->assertForbidden();
    }
}
