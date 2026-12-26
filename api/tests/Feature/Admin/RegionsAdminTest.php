<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Tests\TestCase;

class RegionsAdminTest extends TestCase
{
    public function test_an_admin_sees_every_region_with_its_active_flag(): void
    {
        $response = $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/regions')->assertOk();

        $this->assertSame(
            [['global', 'Asia', true], ['eu', 'Europe', false], ['use', 'US East', false], ['usw', 'US West', false]],
            array_map(fn (array $region) => [$region['code'], $region['name'], $region['active']], $response->json('data')),
        );
    }

    public function test_a_non_admin_gets_403(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/admin/regions')->assertForbidden()->assertJsonPath('error', 'not_admin');
    }

    public function test_the_containers_list_filters_by_a_retired_region(): void
    {
        [, $workspace] = $this->userWithWorkspace();
        $retired = $this->makeContainer($workspace, 'eu');
        $this->makeContainer($workspace, 'global');

        $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/containers?region=eu')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $retired->id)->assertJsonPath('data.0.region.active', false);
    }
}
