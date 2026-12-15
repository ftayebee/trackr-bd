<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Payments\GatewayCredentials;
use App\Support\Settings;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Gateway keys typed into Billing → Payment gateways instead of api/.env. */
class PaymentGatewayCredentialsTest extends TestCase
{
    private const BKASH = ['app_key' => 'bk-app-key-1111', 'app_secret' => 'bk-app-secret-2222', 'username' => 'merchant-user', 'password' => 'bk-password-3333'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->platformAdmin());
        // What api/.env would give: bKash empty, SSLCommerz filled in.
        config(['payments.gateways.bkash' => ['sandbox' => true, 'app_key' => '', 'app_secret' => '', 'username' => '', 'password' => '']]);
        config(['payments.gateways.sslcommerz' => ['sandbox' => true, 'store_id' => 'env-store-id', 'store_password' => 'env-store-pass']]);
    }

    private function save(string $gateway, array $body)
    {
        return $this->putJson("/api/v1/admin/payment-gateways/{$gateway}/credentials", $body);
    }

    private function row(string $gateway): array
    {
        return collect($this->getJson('/api/v1/admin/payment-gateways')->assertOk()->json('data'))->firstWhere('key', $gateway);
    }

    public function test_the_list_names_missing_fields_by_label_and_shows_each_gateways_own_fields(): void
    {
        $bkash = $this->row('bkash');

        $this->assertSame(['App key', 'App secret', 'Username', 'Password'], $bkash['missing']);
        $this->assertSame(['app_key', 'app_secret', 'username', 'password'], array_column($bkash['fields'], 'name'));
        $this->assertSame(['username', 'password', 'hash_key', 'merchant_id', 'store_id', 'return_base'], array_column($this->row('eps')['fields'], 'name'));
        $this->assertSame(['api_key', 'webhook_secret', 'client_side_token'], array_column($this->row('paddle')['fields'], 'name'));
        $this->assertTrue($bkash['sandbox_switch']);
        $this->assertFalse($this->row('stripe')['sandbox_switch']);
    }

    public function test_saving_the_keys_connects_the_gateway_without_echoing_them(): void
    {
        $res = $this->save('bkash', ['values' => self::BKASH])->assertOk();

        $this->assertTrue($res->json('data.configured'));
        $this->assertSame([], $res->json('data.missing'));
        $password = collect($res->json('data.fields'))->firstWhere('name', 'password');
        $this->assertSame(['set' => true, 'source' => 'panel', 'hint' => '3333'], array_intersect_key($password, array_flip(['set', 'source', 'hint'])));
        $this->assertSame('merchant-user', collect($res->json('data.fields'))->firstWhere('name', 'username')['value']);
        foreach (['bk-app-key-1111', 'bk-app-secret-2222', 'bk-password-3333'] as $secret) {
            $this->assertStringNotContainsString($secret, $res->getContent());
            $this->assertStringNotContainsString($secret, $this->getJson('/api/v1/admin/payment-gateways')->getContent());
        }
        $this->assertSame('bk-app-secret-2222', config('payments.gateways.bkash.app_secret'), 'the gateway reads the new key in this request');
        $this->patchJson('/api/v1/admin/payment-gateways/bkash', ['enabled' => true])->assertOk()->assertJsonPath('data.enabled', true);
    }

    public function test_secrets_are_encrypted_at_rest(): void
    {
        $this->save('bkash', ['values' => self::BKASH])->assertOk();

        $stored = DB::table('settings')->where('key', 'payments.bkash.app_secret')->value('value');
        $this->assertNotNull($stored);
        $this->assertStringNotContainsString('bk-app-secret-2222', $stored);
    }

    public function test_a_blank_field_keeps_the_saved_key(): void
    {
        $this->save('bkash', ['values' => self::BKASH])->assertOk();
        $this->save('bkash', ['values' => ['app_key' => '', 'app_secret' => null, 'password' => 'bk-password-new9']])->assertOk();

        $this->assertSame('bk-app-key-1111', config('payments.gateways.bkash.app_key'));
        $this->assertSame('bk-password-new9', config('payments.gateways.bkash.password'));
    }

    public function test_remove_falls_back_to_the_env_value(): void
    {
        $this->save('sslcommerz', ['values' => ['store_id' => 'panel-store', 'store_password' => 'panel-pass-7777']])->assertOk();
        $this->assertSame('panel-pass-7777', config('payments.gateways.sslcommerz.store_password'), 'the panel wins over .env');

        $res = $this->save('sslcommerz', ['clear' => ['store_id', 'store_password']])->assertOk();

        $this->assertSame('env-store-pass', config('payments.gateways.sslcommerz.store_password'));
        $this->assertSame('env-store-id', config('payments.gateways.sslcommerz.store_id'));
        $this->assertSame('env', collect($res->json('data.fields'))->firstWhere('name', 'store_password')['source']);
        $this->assertStringNotContainsString('env-store-id', $res->getContent(), '.env values are not shown');
        $this->assertTrue($res->json('data.configured'));
    }

    public function test_saved_keys_are_applied_when_the_app_starts(): void
    {
        $this->save('bkash', ['values' => self::BKASH])->assertOk();
        config(['payments.gateways.bkash.app_key' => '']); // a fresh process: config from .env again

        Settings::applyRuntimeConfig();

        $this->assertSame('bk-app-key-1111', config('payments.gateways.bkash.app_key'));
    }

    public function test_saved_keys_are_not_baked_into_the_config_cache(): void
    {
        // Containers run `artisan config:cache` on start, which boots a fresh app: if the panel values were applied
        // there, they would be cached as if they came from .env, and Remove could never bring .env back.
        $this->save('bkash', ['values' => self::BKASH])->assertOk();
        config(['payments.gateways.bkash.app_key' => '']);
        $argv = $_SERVER['argv'];

        try {
            foreach (['config:cache', 'optimize'] as $command) {
                $_SERVER['argv'] = ['artisan', $command];
                (new AppServiceProvider($this->app))->applySavedSettings();
                $this->assertSame('', config('payments.gateways.bkash.app_key'), $command);
            }
            $_SERVER['argv'] = ['artisan', 'queue:work'];
            (new AppServiceProvider($this->app))->applySavedSettings();
            $this->assertSame('bk-app-key-1111', config('payments.gateways.bkash.app_key'));
        } finally {
            $_SERVER['argv'] = $argv;
        }
    }

    public function test_the_mode_can_go_back_to_the_env_setting(): void
    {
        $this->assertSame('env', $this->row('bkash')['sandbox_source']);
        $this->save('bkash', ['sandbox' => false])->assertOk()->assertJsonPath('data.sandbox_source', 'panel');

        $res = $this->save('bkash', ['clear' => ['sandbox']])->assertOk();

        $this->assertTrue((bool) config('payments.gateways.bkash.sandbox'));
        $this->assertTrue($res->json('data.sandbox'));
        $this->assertSame('env', $res->json('data.sandbox_source'));
        $this->save('stripe', ['clear' => ['sandbox']])->assertStatus(422);
    }

    public function test_applying_saved_settings_reads_the_store_once(): void
    {
        $this->save('bkash', ['values' => self::BKASH])->assertOk();
        $reads = 0;
        Event::listen([CacheHit::class, CacheMissed::class], function ($e) use (&$reads) {
            if ($e->key === 'settings:all') {
                $reads++;
            }
        });

        Settings::applyRuntimeConfig();

        $this->assertSame(1, $reads, 'runs on every request and every queued job');
        $this->assertSame('bk-app-key-1111', config('payments.gateways.bkash.app_key'));
    }

    public function test_the_saved_keys_record_who_changed_them(): void
    {
        $this->save('bkash', ['values' => self::BKASH])->assertOk();

        $this->assertSame(auth()->id(), DB::table('settings')->where('key', 'payments.bkash.app_key')->value('updated_by'));
    }

    public function test_the_sandbox_switch_is_saved_and_applied(): void
    {
        $res = $this->save('bkash', ['sandbox' => false])->assertOk();

        $this->assertFalse($res->json('data.sandbox'));
        $this->assertFalse((bool) config('payments.gateways.bkash.sandbox'));
        $this->save('stripe', ['sandbox' => false])->assertStatus(422)->assertJsonValidationErrors('sandbox');
    }

    public function test_paddle_keys_also_reach_cashier_and_the_webhook_url_is_shown(): void
    {
        $res = $this->save('paddle', ['values' => ['api_key' => 'pdl_apikey_4444', 'webhook_secret' => 'pdl_whsec_5555', 'client_side_token' => 'test_clienttoken'], 'sandbox' => true])->assertOk();

        $this->assertSame('pdl_apikey_4444', config('services.paddle.api_key'));
        $this->assertSame('pdl_apikey_4444', config('cashier.api_key'));
        $this->assertSame('pdl_whsec_5555', config('cashier.webhook_secret'));
        $this->assertSame('test_clienttoken', config('cashier.client_side_token'));
        $this->assertTrue((bool) config('cashier.sandbox'));
        $this->assertStringEndsWith('/paddle/webhook', $res->json('data.webhook_url'));
        $this->assertStringEndsWith('/stripe/webhook', $this->row('stripe')['webhook_url']);
        $this->assertNull($this->row('bkash')['webhook_url']);
    }

    public function test_webhook_urls_point_at_the_api_host_not_the_page_that_asked(): void
    {
        // The admin page is reached through the web app's proxy, which only forwards /api, /auth and /sanctum.
        config(['app.url' => 'https://api.example.test']);

        $rows = collect($this->withHeaders(['X-Forwarded-Host' => 'example.test', 'X-Forwarded-Proto' => 'https'])
            ->getJson('/api/v1/admin/payment-gateways')->assertOk()->json('data'))->keyBy('key');

        $this->assertSame('https://api.example.test/paddle/webhook', $rows['paddle']['webhook_url']);
        $this->assertSame('https://api.example.test/stripe/webhook', $rows['stripe']['webhook_url']);
    }

    public function test_the_audit_log_names_fields_never_values(): void
    {
        $this->save('bkash', ['values' => self::BKASH])->assertOk();

        $log = AuditLog::where('action', 'payment_gateway.keys_updated')->latest('id')->firstOrFail();
        $this->assertSame('bkash', $log->properties['gateway']);
        $this->assertEqualsCanonicalizing(['app_key', 'app_secret', 'username', 'password'], $log->properties['fields']);
        $this->assertStringNotContainsString('bk-app-secret-2222', json_encode($log->properties));
    }

    public function test_refuses_unknown_fields_gateways_and_non_admins(): void
    {
        $this->save('bkash', ['values' => ['store_id' => 'x']])->assertStatus(422)->assertJsonValidationErrors('values');
        $this->save('bkash', ['clear' => ['hash_key']])->assertStatus(422);
        $this->save('nope', ['values' => []])->assertNotFound();

        $this->actingAs(User::factory()->create());
        $this->save('bkash', ['values' => self::BKASH])->assertForbidden();
        $this->assertSame('', (string) config('payments.gateways.bkash.app_key'));
    }

    public function test_the_catalogue_covers_every_gateway_the_registry_knows(): void
    {
        $this->assertSame(['paddle', 'stripe', 'bkash', 'sslcommerz', 'eps'], array_keys(GatewayCredentials::FIELDS));
    }
}
