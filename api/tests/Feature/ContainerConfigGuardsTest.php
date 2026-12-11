<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Jobs\ProvisionContainerJob;
use App\Support\GtmConfig;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ContainerConfigGuardsTest extends TestCase
{
    public function test_config_with_line_breaks_or_spaces_is_rejected(): void
    {
        $this->assertFalse(GtmConfig::isValid(self::CONFIG."\nAPP_KEY\nDB_PASSWORD"));
        $this->assertFalse(GtmConfig::isValid(substr(self::CONFIG, 0, 10).' '.substr(self::CONFIG, 10)));
        $this->assertTrue(GtmConfig::isValid('  '.self::CONFIG."\n"), 'surrounding whitespace is still trimmed');

        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $this->actingAs($user)->putJson("/api/v1/containers/{$container->id}/config", ['gtm_config' => self::CONFIG."\nAPP_KEY"])
            ->assertUnprocessable();
    }

    public function test_disabled_container_cannot_be_redeployed_by_its_owner(): void
    {
        Queue::fake();
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->forceFill(['status' => ContainerStatus::Disabled])->saveQuietly();

        $this->actingAs($user)->putJson("/api/v1/containers/{$container->id}/config", ['gtm_config' => self::CONFIG])
            ->assertStatus(409);

        $this->assertSame(ContainerStatus::Disabled, $container->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_paused_container_keeps_new_config_without_deploying(): void
    {
        Queue::fake();
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->forceFill(['status' => ContainerStatus::Paused])->saveQuietly();

        $this->actingAs($user)->putJson("/api/v1/containers/{$container->id}/config", ['gtm_config' => self::CONFIG])
            ->assertOk();

        $this->assertSame(ContainerStatus::Paused, $container->fresh()->status);
        $this->assertSame('GTM-TEST1234', $container->fresh()->gtm_container_id);
        Queue::assertNotPushed(ProvisionContainerJob::class);
    }

    public function test_server_url_prefers_an_active_custom_domain(): void
    {
        config(['platform.gateway.public_scheme' => 'http', 'platform.gateway.public_port' => 8780]);
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $this->actingAs($user);

        $this->getJson("/api/v1/containers/{$container->id}")
            ->assertJsonPath('data.server_url', "http://{$container->builtinHost()}:8780");

        $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);
        $this->getJson("/api/v1/containers/{$container->id}")
            ->assertJsonPath('data.server_url', 'http://data.shop.com:8780');
    }
}
