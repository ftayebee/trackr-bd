<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Plan;
use Tests\TestCase;

class ContainerTest extends TestCase
{
    public function test_create_without_config_waits_for_config(): void
    {
        $this->activateRegions('usw');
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

    public function test_create_with_config_records_config_set(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $workspace->forceFill(['plan_id' => Plan::where('code', 'pro')->value('id')])->save();

        $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop', 'gtm_config' => self::CONFIG])
            ->assertCreated();
        $this->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Bare'])->assertCreated();

        $log = AuditLog::where('action', 'container.config_set')->sole();
        $this->assertSame($user->id, $log->actor_id);
        $this->assertSame('Shop', Container::find($log->subject_id)->name);
        $this->assertArrayHasKey('gtm_container_id', $log->properties);
        $this->assertStringNotContainsString(self::CONFIG, json_encode($log->properties));
    }

    public function test_domains_count_excludes_builtin(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);

        $this->actingAs($user)->getJson("/api/v1/workspaces/{$workspace->id}/containers")->assertOk()
            ->assertJsonPath('data.0.domains_count', 1);
    }

    public function test_setup_progress_toggles_manual_steps_only(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $this->actingAs($user);

        $this->patchJson("/api/v1/containers/{$container->id}/setup", ['step' => 'server_url', 'done' => true])->assertOk()
            ->assertJsonPath('data.setup_progress', ['server_url' => true]);
        $this->patchJson("/api/v1/containers/{$container->id}/setup", ['step' => 'meta', 'done' => true])->assertOk();
        $this->patchJson("/api/v1/containers/{$container->id}/setup", ['step' => 'server_url', 'done' => false])->assertOk()
            ->assertJsonPath('data.setup_progress', ['server_url' => false, 'meta' => true]);

        foreach (['domain', 'install', 'gtm_server', 'container', 'bogus'] as $step) {
            $this->patchJson("/api/v1/containers/{$container->id}/setup", ['step' => $step, 'done' => true])
                ->assertUnprocessable()->assertJsonValidationErrors(['step']);
        }
        $this->patchJson("/api/v1/containers/{$container->id}/setup", ['step' => 'test'])
            ->assertUnprocessable()->assertJsonValidationErrors(['done']);

        [$stranger] = $this->userWithWorkspace();
        $this->actingAs($stranger)->patchJson("/api/v1/containers/{$container->id}/setup", ['step' => 'test', 'done' => true])->assertForbidden();
        $this->assertSame(['server_url' => false, 'meta' => true], $container->fresh()->setup_progress);
    }

    public function test_web_container_id_and_serving_path_are_saved(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $url = "/api/v1/containers/{$container->id}/web-gtm";
        $this->actingAs($user);

        $this->getJson("/api/v1/containers/{$container->id}")->assertOk()->assertJsonPath('data.web_gtm_id', null);
        $this->putJson($url, ['web_gtm_id' => 'GTM-ABC1234', 'gtm_serving_path' => '/abc123'])->assertOk()
            ->assertJsonPath('data.web_gtm_id', 'GTM-ABC1234');
        $this->getJson("/api/v1/containers/{$container->id}")
            ->assertJsonPath('data.web_gtm_id', 'GTM-ABC1234')->assertJsonPath('data.gtm_serving_path', '/abc123');

        foreach (['', 'G-ABC1234', 'gtm-abc1234', "GTM-ABC1234'+alert(1)+'"] as $bad) {
            $this->putJson($url, ['web_gtm_id' => $bad])->assertUnprocessable()->assertJsonValidationErrors('web_gtm_id');
        }
        foreach (["/a';alert(1)//", '/a</script>', '/a b', '/../x', '/a//b', 'abc'] as $bad) {
            $this->putJson($url, ['web_gtm_id' => 'GTM-ABC1234', 'gtm_serving_path' => $bad])->assertUnprocessable()->assertJsonValidationErrors('gtm_serving_path');
        }

        [$stranger] = $this->userWithWorkspace();
        $this->actingAs($stranger)->putJson($url, ['web_gtm_id' => 'GTM-EVIL123'])->assertForbidden();
        $this->assertSame('GTM-ABC1234', $container->fresh()->web_gtm_id);

        // Saving without a path clears it.
        $this->actingAs($user)->putJson($url, ['web_gtm_id' => 'GTM-NEW1234'])->assertOk()->assertJsonPath('data.gtm_serving_path', null);
    }

    public function test_config_string_provisions_the_container(): void
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $id = $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'Shop', 'region' => 'global'])->json('data.id');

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
