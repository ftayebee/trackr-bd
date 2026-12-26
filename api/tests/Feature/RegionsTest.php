<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Region;
use App\Support\Settings;
use Tests\TestCase;

class RegionsTest extends TestCase
{
    public function test_global_is_listed_first(): void
    {
        $this->activateRegions('eu', 'use', 'usw');

        $res = $this->getJson('/api/v1/regions')->assertOk();

        $res->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.code', 'global')
            ->assertJsonPath('data.0.name', 'Asia')
            ->assertJsonPath('data.0.location', 'Asia');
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
        $this->activateRegions('eu');
        Settings::set(['defaults.region' => 'eu'], $this->platformAdmin());

        $this->runDefaultRegionMigration();

        $this->assertSame('global', Settings::get('defaults.region'));
    }

    public function test_migration_keeps_a_deliberate_choice(): void
    {
        $this->activateRegions('usw');
        Settings::set(['defaults.region' => 'usw'], $this->platformAdmin());

        $this->runDefaultRegionMigration();

        $this->assertSame('usw', Settings::get('defaults.region'));
    }

    public function test_migration_adds_global_when_the_catalog_was_not_reseeded(): void
    {
        Region::where('code', 'global')->delete();
        $this->activateRegions('eu');
        Settings::set(['defaults.region' => 'eu'], $this->platformAdmin());

        $this->runDefaultRegionMigration();

        $global = Region::where('code', 'global')->firstOrFail();
        $this->assertSame(['Global', 'Worldwide', 'global.'.config('platform.tracking_base_domain'), 0, true],
            [$global->name, $global->location, $global->ingress_host, (int) $global->sort, (bool) $global->active]);
        $this->assertSame('global', Settings::get('defaults.region'));
        $this->getJson('/api/v1/regions')->assertJsonPath('data.0.code', 'global');
    }

    public function test_migration_leaves_an_existing_global_row_alone(): void
    {
        Region::where('code', 'global')->update(['active' => false, 'ingress_host' => 'custom.example']);

        $this->runDefaultRegionMigration();

        $this->assertSame(1, Region::where('code', 'global')->count());
        $this->assertSame('custom.example', Region::where('code', 'global')->value('ingress_host'));
    }

    private function runDefaultRegionMigration(): void
    {
        $migration = require database_path('migrations/2026_12_13_100000_add_sort_to_regions_and_global_default.php');
        $migration->moveDefaultRegion();
    }
}
