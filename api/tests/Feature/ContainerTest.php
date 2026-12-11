<?php

namespace Tests\Feature;

use App\Models\Container;
use Tests\TestCase;

class ContainerTest extends TestCase
{
    public function test_create_without_config_waits_for_config(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();

        $res = $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Ironflue', 'region' => 'usw'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'awaiting_config')
            ->assertJsonPath('data.plan.code', 'free')
            ->assertJsonPath('data.domains.0.kind', 'builtin')
            ->assertJsonPath('data.domains.0.status', 'active');

        $container = Container::firstOrFail();
        $this->assertMatchesRegularExpression('/^[a-z][a-z0-9]{7}$/', $container->public_id);
        $res->assertJsonPath('data.builtin_url', "https://{$container->public_id}.usw.trk.example.io");
        $this->assertStringStartsWith('ctk_', $res->json('api_key'));
        $this->assertSame(hash('sha256', $res->json('api_key')), $container->api_key_hash);
    }

    public function test_config_string_provisions_the_container(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $id = $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop', 'region' => 'eu'])->json('data.id');

        $this->putJson("/api/v1/containers/{$id}/config", ['gtm_config' => 'garbage'])
            ->assertUnprocessable()->assertJsonValidationErrors('gtm_config');

        $this->putJson("/api/v1/containers/{$id}/config", ['gtm_config' => self::CONFIG])
            ->assertOk()
            ->assertJsonPath('data.gtm_container_id', 'GTM-TEST1234')
            ->assertJsonPath('data.runtime_simulated', true);

        $container = Container::find($id);
        $this->assertSame('running', $container->status->value); // queue is sync in tests
        $this->assertSame(self::CONFIG, $container->gtm_config);
        $this->assertNotSame(self::CONFIG, $container->getRawOriginal('gtm_config'), 'config must be encrypted at rest');
        $this->assertArrayNotHasKey('gtm_config', $this->getJson("/api/v1/containers/{$id}")->json('data'));
    }

    public function test_rotate_api_key_and_delete(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->rotateApiKey();
        $old = $container->api_key_hash;

        $key = $this->actingAs($user)->postJson("/api/v1/containers/{$container->id}/api-key")->assertOk()->json('api_key');
        $this->assertNotSame($old, $container->fresh()->api_key_hash);
        $this->assertSame(hash('sha256', $key), $container->fresh()->api_key_hash);

        $this->deleteJson("/api/v1/containers/{$container->id}")->assertNoContent();
        $this->assertSoftDeleted($container);
        $this->assertDatabaseCount('domains', 0);
    }

    public function test_unknown_region_is_rejected(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'x', 'region' => 'mars'])
            ->assertJsonValidationErrors('region');
    }
}
