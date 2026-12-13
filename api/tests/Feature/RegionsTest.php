<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Support\Settings;
use Tests\TestCase;

class RegionsTest extends TestCase
{
    public function test_global_is_listed_first(): void
    {
        $res = $this->getJson('/api/v1/regions')->assertOk();

        $res->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.code', 'global')
            ->assertJsonPath('data.0.name', 'Global')
            ->assertJsonPath('data.0.location', 'Worldwide');
        $this->assertSame(['global', 'eu', 'use', 'usw'], array_column($res->json('data'), 'code'));
    }

    public function test_container_without_region_lands_in_global(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();

        $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop'])
            ->assertCreated()
            ->assertJsonPath('data.region.code', 'global');

        $domain = Container::firstOrFail()->domains()->firstOrFail();
        $this->assertSame('global.'.config('platform.tracking_base_domain'), $domain->expected_target);
    }

    public function test_migration_moves_stored_eu_default_to_global(): void
    {
        Settings::set(['defaults.region' => 'eu'], $this->platformAdmin());

        $this->runDefaultRegionMigration();

        $this->assertSame('global', Settings::get('defaults.region'));
    }

    public function test_migration_keeps_a_deliberate_choice(): void
    {
        Settings::set(['defaults.region' => 'usw'], $this->platformAdmin());

        $this->runDefaultRegionMigration();

        $this->assertSame('usw', Settings::get('defaults.region'));
    }

    private function runDefaultRegionMigration(): void
    {
        $migration = require database_path('migrations/2026_12_13_100000_add_sort_to_regions_and_global_default.php');
        $migration->moveDefaultRegion();
    }
}
