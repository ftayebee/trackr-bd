<?php

namespace Tests\Feature;

use App\Models\Container;
use Tests\TestCase;

class PluginApiTest extends TestCase
{
    private function containerWithKey(): array
    {
        [, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace, plan: 'pro');
        $container->forceFill(['gtm_config' => self::CONFIG, 'gtm_container_id' => 'GTM-TEST1234', 'status' => 'running'])->save();

        return [$container->fresh(), $container->rotateApiKey()];
    }

    private function asPlugin(string $header)
    {
        return $this->withHeaders(['Authorization' => $header])->getJson('/api/v1/plugin/container');
    }

    public function test_valid_key_returns_container_info_without_secrets(): void
    {
        [$c, $key] = $this->containerWithKey();

        $res = $this->asPlugin("Bearer {$key}")->assertOk()->assertExactJson([
            'public_id' => $c->public_id,
            'name' => 'Main site',
            'status' => 'running',
            'region' => 'eu',
            'plan' => 'pro',
            'builtin_url' => "https://{$c->public_id}.eu.trk.example.io",
            'server_url' => "https://{$c->public_id}.eu.trk.example.io",
            'custom_domains' => [],
        ]);

        $body = $res->getContent();
        foreach ([self::CONFIG, $key, hash('sha256', $key), 'gtm_config', 'api_key'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
    }

    public function test_server_url_prefers_active_custom_domain(): void
    {
        [$c, $key] = $this->containerWithKey();
        $c->domains()->create(['host' => 'pending.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'pending_dns']);
        $c->domains()->create(['host' => 'data.shop.com', 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => 'active']);

        $this->asPlugin("Bearer {$key}")->assertOk()
            ->assertJsonPath('server_url', 'https://data.shop.com')
            ->assertJsonPath('custom_domains', ['data.shop.com']);
    }

    public function test_unknown_malformed_missing_or_deleted_key_is_401_with_same_body(): void
    {
        [$c, $key] = $this->containerWithKey();
        [, $deletedKey] = $this->containerWithKey();
        Container::where('api_key_hash', hash('sha256', $deletedKey))->firstOrFail()->delete();

        $bodies = [];
        foreach ([
            'Bearer ctk_'.str_repeat('x', 40),
            "Bearer {$deletedKey}",
            'Bearer '.substr($key, 4), // no ctk_ prefix
            "Basic {$key}",
            'Bearer ',
            '',
        ] as $header) {
            $res = $header === '' ? $this->getJson('/api/v1/plugin/container') : $this->asPlugin($header);
            $res->assertUnauthorized();
            $bodies[] = $res->getContent();
        }
        $this->assertCount(1, array_unique($bodies), 'every failure looks the same');
        $this->assertStringContainsString('invalid_api_key', $bodies[0]);
    }

    public function test_update_feed_returns_version(): void
    {
        $this->getJson('/api/v1/plugin/update')->assertOk()
            ->assertJsonStructure(['version', 'download_url', 'requires', 'tested', 'changelog'])
            ->assertJsonPath('version', json_decode(file_get_contents(resource_path('wp-plugin.json')), true)['version']);
    }
}
