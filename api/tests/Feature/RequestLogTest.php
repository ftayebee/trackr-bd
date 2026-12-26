<?php

namespace Tests\Feature;

use App\Services\Usage\InMemoryRequestLogSource;
use App\Services\Usage\RequestLogSource;
use App\Services\Usage\UsageRollup;
use App\Services\Usage\UsageSource;
use Tests\TestCase;

class RequestLogTest extends TestCase
{
    private function source(): InMemoryRequestLogSource
    {
        return app(RequestLogSource::class);
    }

    /** An entry the way the gateway stores it (newest first in the list). */
    private function entry(\DateTimeInterface $at, string $path = '/g/collect', ?string $event = 'page_view'): array
    {
        return ['t' => $at->getTimestamp() * 1000, 'm' => 'GET', 'p' => $path, 'h' => 'data.shop.com', 's' => 200, 'd' => 1.25, 'b' => 35, 'e' => $event ?? ''];
    }

    private function containerOn(string $plan): array
    {
        [$user, $workspace] = $this->userWithWorkspace();

        return [$user, $this->makeContainer($workspace, plan: $plan)];
    }

    public function test_pro_container_sees_entries_within_three_days(): void
    {
        $this->freezeSecond();
        [$user, $c] = $this->containerOn('pro');
        $this->source()->entries[$c->public_id] = [
            $this->entry(now()->subDay()),
            $this->entry(now()->subDays(4), '/old', null),
        ];

        $res = $this->actingAs($user)->getJson("/api/v1/containers/{$c->id}/requests")->assertOk();

        $res->assertJsonPath('retention_days', 3);
        $res->assertJsonCount(1, 'entries');
        $res->assertJsonPath('entries.0', [
            'at' => now()->subDay()->startOfSecond()->toIso8601ZuluString('millisecond'),
            'method' => 'GET',
            'path' => '/g/collect',
            'host' => 'data.shop.com',
            'status' => 200,
            'duration_ms' => 1.25,
            'bytes' => 35,
            'event' => 'page_view',
        ]);
    }

    public function test_business_keeps_thirty_days(): void
    {
        [$user, $c] = $this->containerOn('business');
        $this->source()->entries[$c->public_id] = [
            $this->entry(now()->subDays(4)),
            $this->entry(now()->subDays(29), '/twenty-nine', null),
            $this->entry(now()->subDays(31), '/thirty-one'),
        ];

        $res = $this->actingAs($user)->getJson("/api/v1/containers/{$c->id}/requests")->assertOk();

        $res->assertJsonPath('retention_days', 30);
        $res->assertJsonCount(2, 'entries');
        $res->assertJsonPath('entries.1.path', '/twenty-nine');
        $res->assertJsonPath('entries.1.event', null);
    }

    public function test_free_plan_gets_no_entries(): void
    {
        [$user, $c] = $this->containerOn('free');
        $this->source()->entries[$c->public_id] = [$this->entry(now()->subMinute())];

        $this->actingAs($user)->getJson("/api/v1/containers/{$c->id}/requests")->assertOk()
            ->assertExactJson(['retention_days' => 0, 'entries' => []]);
    }

    public function test_other_workspace_cannot_read_the_log(): void
    {
        [, $c] = $this->containerOn('pro');
        [$stranger] = $this->userWithWorkspace();

        $this->getJson("/api/v1/containers/{$c->id}/requests")->assertUnauthorized();
        $this->actingAs($stranger)->getJson("/api/v1/containers/{$c->id}/requests")->assertForbidden();
    }

    public function test_rollup_sets_first_request_at_once(): void
    {
        [$user, $c] = $this->containerOn('free');
        $this->travelTo(now()->setTime(12, 30));
        $this->assertNull($c->fresh()->first_request_at);

        app(UsageSource::class)->hours['gw:usage:'.now()->utc()->format('YmdH')] = [$c->public_id => '3'];
        app(UsageRollup::class)->run(now());
        $first = $c->fresh()->first_request_at;
        $this->assertNotNull($first);

        $this->travel(2)->hours();
        app(UsageSource::class)->hours['gw:usage:'.now()->utc()->format('YmdH')] = [$c->public_id => '9'];
        app(UsageRollup::class)->run(now());
        $this->assertTrue($first->equalTo($c->fresh()->first_request_at), 'first_request_at never moves');

        $this->actingAs($user)->getJson("/api/v1/containers/{$c->id}")->assertOk()
            ->assertJsonPath('data.first_request_at', $first->toJSON());
    }
}
