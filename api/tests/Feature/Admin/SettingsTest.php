<?php

namespace Tests\Feature\Admin;

use App\Mail\TestEmail;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Plan;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Support\BdtPrice;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    private function register(string $email)
    {
        return $this->postJson('/auth/register', [
            'name' => 'New Person', 'email' => $email,
            'password' => 'secret-password-1', 'password_confirmation' => 'secret-password-1',
        ]);
    }

    public function test_defaults_returned_when_unset(): void
    {
        $this->assertTrue(Settings::get('signup.open'));
        $this->assertSame(80, Settings::get('limits.warn_percent'));
        $this->assertSame(3, Settings::get('limits.grace_days'));
        $this->assertSame([], Settings::get('signup.allowed_domains'));

        $this->actingAs($this->platformAdmin())->getJson('/api/v1/admin/settings')->assertOk()
            ->assertJsonPath('data.limits.block_percent', 110)
            ->assertJsonPath('data.defaults.plan', 'free')
            ->assertJsonPath('data.defaults.region', 'global')
            ->assertJsonPath('data.mail.password', ['set' => false, 'hint' => '']);
    }

    public function test_whatsapp_setting_validates_and_appears_on_platform(): void
    {
        $this->getJson('/api/v1/platform')->assertOk()
            ->assertJsonPath('company.whatsapp', null)
            ->assertJsonPath('bdt_per_usd', 122);

        $this->actingAs($this->platformAdmin());
        $this->patchJson('/api/v1/admin/settings', ['company' => ['whatsapp' => 'call me']])
            ->assertUnprocessable()->assertJsonValidationErrors(['company.whatsapp']);
        $this->patchJson('/api/v1/admin/settings', ['billing' => ['bdt_per_usd' => 0]])
            ->assertUnprocessable()->assertJsonValidationErrors(['billing.bdt_per_usd']);
        $this->patchJson('/api/v1/admin/settings', ['company' => ['whatsapp' => '+880 1711 000000'], 'billing' => ['bdt_per_usd' => 121.5]])
            ->assertOk();

        $this->getJson('/api/v1/platform')->assertOk()
            ->assertJsonPath('company.whatsapp', '+880 1711 000000')
            ->assertJsonPath('bdt_per_usd', 121.5);
        $this->getJson('/api/v1/admin/settings')->assertOk()
            ->assertJsonPath('data.company.whatsapp', '+880 1711 000000')
            ->assertJsonPath('data.billing.bdt_per_usd', 121.5);
    }

    public function test_tracking_ids_validate_and_appear_on_platform(): void
    {
        $this->getJson('/api/v1/platform')->assertOk()
            ->assertJsonPath('tracking', ['gtm_id' => null, 'gtm_server_url' => null, 'meta_pixel_id' => null, 'google_ads_id' => null]);

        $this->actingAs($this->platformAdmin());
        $this->patchJson('/api/v1/admin/settings', ['tracking' => [
            'gtm_id' => 'GTM-<script>', 'gtm_server_url' => 'http://data.trackr.bd', 'meta_pixel_id' => '12ab', 'google_ads_id' => 'G-123456',
        ]])->assertUnprocessable()->assertJsonValidationErrors([
            'tracking.gtm_id', 'tracking.gtm_server_url', 'tracking.meta_pixel_id', 'tracking.google_ads_id',
        ])->assertJsonPath('errors', fn (array $errors) => $errors['tracking.gtm_id'] === ['Enter a web container ID like GTM-ABC1234.']);

        $this->patchJson('/api/v1/admin/settings', ['tracking' => [
            'gtm_id' => 'gtm-abc123', 'gtm_server_url' => 'https://data.trackr.bd/', 'meta_pixel_id' => '1234567890123456', 'google_ads_id' => 'aw-1234567890',
        ]])->assertOk()->assertJsonPath('data.tracking.gtm_id', 'GTM-ABC123');

        $this->getJson('/api/v1/platform')->assertOk()->assertJsonPath('tracking', [
            'gtm_id' => 'GTM-ABC123', 'gtm_server_url' => 'https://data.trackr.bd', 'meta_pixel_id' => '1234567890123456', 'google_ads_id' => 'AW-1234567890',
        ]);

        // Clearing an ID stops that tag loading.
        $this->patchJson('/api/v1/admin/settings', ['tracking' => ['meta_pixel_id' => '']])->assertOk();
        $this->getJson('/api/v1/platform')->assertJsonPath('tracking.meta_pixel_id', null);
    }

    public function test_plan_bdt_falls_back_to_rate(): void
    {
        $plans = collect($this->getJson('/api/v1/plans')->assertOk()->json('data'))->keyBy('code');

        // Seeded plans carry admin taka prices, which win; longer periods are monthly × months less their discount.
        $this->assertSame(['month' => 899, 'quarter' => 2562, 'half' => 4855, 'year' => 8954], $plans['pro']['bdt']);
        $this->assertSame(['month' => 4499, 'quarter' => 12822, 'half' => 24295, 'year' => 44810], $plans['business']['bdt']);
        $this->assertSame(['month' => 0, 'quarter' => null, 'half' => null, 'year' => 0], $plans['free']['bdt'], 'Free has no taka price, only $0 at the rate');

        // Without one, dollars at the rate, to the nearest ৳10.
        Plan::where('code', 'pro')->update(['price_bdt_month' => null, 'price_bdt_year' => null]);
        $pro = collect($this->getJson('/api/v1/plans')->assertOk()->json('data'))->firstWhere('code', 'pro');
        $this->assertSame(['month' => 1100, 'quarter' => null, 'half' => null, 'year' => 10980], $pro['bdt'], '9 × 122 = 1098 → 1100; no USD price for 3 or 6 months');
        Settings::set(['billing.bdt_per_usd' => 121.5]);
        $this->assertSame(1090, BdtPrice::for(Plan::where('code', 'pro')->first(), 'month'), '9 × 121.5 = 1093.5 → 1090');
        Plan::where('code', 'pro')->first()->prices()->update(['active' => false]);
        $this->assertNull(BdtPrice::for(Plan::where('code', 'pro')->first(), 'month'), 'no USD price and no admin price: nothing to show');
    }

    public function test_plan_bdt_prefers_admin_price(): void
    {
        Plan::where('code', 'pro')->update(['price_bdt_month' => 250000, 'price_bdt_year' => null]); // poisha

        $pro = collect($this->getJson('/api/v1/plans')->assertOk()->json('data'))->firstWhere('code', 'pro');

        $this->assertSame(['month' => 2500, 'quarter' => 7125, 'half' => 13500, 'year' => 24900], $pro['bdt'], 'every period comes from the monthly taka price');
        $this->assertSame(2500, BdtPrice::for(Plan::where('code', 'pro')->first(), 'month'));
    }

    public function test_set_validates_types_and_rules(): void
    {
        $this->actingAs($this->platformAdmin());

        $this->patchJson('/api/v1/admin/settings', [
            'limits' => ['block_percent' => 50],
            'defaults' => ['region' => 'mars'],
            'company' => ['support_email' => 'not-an-email'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['limits.block_percent', 'defaults.region', 'company.support_email']);

        $this->patchJson('/api/v1/admin/settings', [
            'limits' => ['grace_days' => '5'],
            'signup' => ['open' => false, 'allowed_domains' => ['Acme.com']],
            'company' => ['legal_name' => 'Trackr Ltd'],
        ])->assertOk()->assertJsonPath('data.limits.grace_days', 5)->assertJsonPath('data.signup.open', false);

        $this->assertSame(5, Settings::get('limits.grace_days'));
        $this->assertSame(['acme.com'], Settings::get('signup.allowed_domains'));
        $log = AuditLog::where('action', 'settings.updated')->sole();
        $this->assertEqualsCanonicalizing(['limits.grace_days', 'signup.open', 'signup.allowed_domains', 'company.legal_name'], $log->properties['keys']);
    }

    public function test_secret_is_encrypted_at_rest_and_never_returned(): void
    {
        $this->actingAs($this->platformAdmin());

        $res = $this->patchJson('/api/v1/admin/settings', ['mail' => ['password' => 'hunter2-smtp-pass']])->assertOk()
            ->assertJsonPath('data.mail.password', ['set' => true, 'hint' => 'pass']);

        $this->assertStringNotContainsString('hunter2', $res->getContent());
        $raw = DB::table('settings')->where('key', 'mail.password')->value('value');
        $this->assertStringNotContainsString('hunter2', $raw);
        $this->assertSame('hunter2-smtp-pass', Settings::get('mail.password'));
        $this->assertStringNotContainsString('hunter2', json_encode(AuditLog::sole()->properties));

        // A blank value (a form left empty) leaves the secret alone; {"clear": true} removes it.
        $this->patchJson('/api/v1/admin/settings', ['mail' => ['password' => '']])->assertOk();
        $this->patchJson('/api/v1/admin/settings', ['mail' => ['password' => null]])->assertOk();
        $this->assertSame('hunter2-smtp-pass', Settings::get('mail.password'));
        $this->patchJson('/api/v1/admin/settings', ['mail' => ['password' => ['clear' => true]]])->assertOk()
            ->assertJsonPath('data.mail.password.set', false);
    }

    public function test_signup_closed_blocks_registration(): void
    {
        Settings::set(['signup.open' => false], $this->platformAdmin());

        $this->register('new@example.com')->assertUnprocessable()->assertJsonPath('errors.email.0', 'Sign-up is closed.');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_invited_email_can_register_while_signup_closed(): void
    {
        [$owner, $ws] = $this->userWithWorkspace();
        Settings::set(['signup.open' => false], $this->platformAdmin());
        WorkspaceInvitation::create([
            'workspace_id' => $ws->id, 'email' => 'invited@example.com', 'role' => 'viewer',
            'token_hash' => hash('sha256', Str::random(40)), 'invited_by' => $owner->id, 'expires_at' => now()->addDay(),
        ]);

        $this->register('invited@example.com')->assertCreated();
    }

    public function test_allowed_domains_restrict_signup(): void
    {
        Settings::set(['signup.allowed_domains' => ['acme.com']], $this->platformAdmin());

        $this->register('someone@other.com')->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->register('someone@ACME.com')->assertCreated();
    }

    public function test_new_container_uses_default_plan_and_region_settings(): void
    {
        $this->activateRegions('usw');
        Settings::set(['defaults.plan' => 'pro', 'defaults.region' => 'usw'], $this->platformAdmin());
        [$ada, $ws] = $this->userWithWorkspace();

        $id = $this->actingAs($ada)->postJson("/api/v1/workspaces/{$ws->id}/containers", ['name' => 'Shop'])
            ->assertCreated()->json('data.id');

        $container = Container::find($id);
        $this->assertSame(Plan::where('code', 'pro')->value('id'), $container->plan_id);
        $this->assertSame(Region::where('code', 'usw')->value('id'), $container->region_id);
    }

    public function test_platform_endpoint_public_and_shows_maintenance(): void
    {
        $this->getJson('/api/v1/platform')->assertOk()
            ->assertJsonPath('maintenance.enabled', false)->assertJsonPath('signup_open', true);

        Settings::set([
            'maintenance.enabled' => true, 'maintenance.message' => 'Upgrading the EU region at 02:00 UTC.',
            'company.legal_name' => 'Trackr Ltd', 'company.support_email' => 'help@trackr.test',
        ], $this->platformAdmin());

        $this->getJson('/api/v1/platform')->assertOk()->assertExactJson([
            'maintenance' => ['enabled' => true, 'message' => 'Upgrading the EU region at 02:00 UTC.'],
            'signup_open' => true,
            'company' => ['name' => 'Trackr Ltd', 'support_email' => 'help@trackr.test', 'whatsapp' => null],
            'tracking' => ['gtm_id' => null, 'gtm_server_url' => null, 'meta_pixel_id' => null, 'google_ads_id' => null],
            'bdt_per_usd' => 122,
            'billing' => ['usd' => true, 'periods' => [
                ['interval' => 'month', 'months' => 1, 'discount' => 0],
                ['interval' => 'quarter', 'months' => 3, 'discount' => 5],
                ['interval' => 'half', 'months' => 6, 'discount' => 10],
                ['interval' => 'year', 'months' => 12, 'discount' => 17],
            ]],
        ]);
    }

    public function test_mail_settings_override_mailer_config(): void
    {
        $this->actingAs($this->platformAdmin())->patchJson('/api/v1/admin/settings', ['mail' => [
            'host' => 'smtp.mailer.test', 'port' => 2525, 'username' => 'apikey', 'password' => 'smtp-secret',
            'encryption' => 'tls', 'from_address' => 'noreply@trackr.test', 'from_name' => 'Trackr',
        ]])->assertOk();

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.mailer.test', config('mail.mailers.smtp.host'));
        $this->assertSame(2525, config('mail.mailers.smtp.port'));
        $this->assertSame('smtp-secret', config('mail.mailers.smtp.password'));
        $this->assertSame('noreply@trackr.test', config('mail.from.address'));
    }

    public function test_send_test_email(): void
    {
        Mail::fake();

        $this->actingAs($this->platformAdmin())->postJson('/api/v1/admin/settings/test-email', ['to' => 'ops@trackr.test'])
            ->assertOk();

        Mail::assertSent(TestEmail::class, fn ($m) => $m->hasTo('ops@trackr.test'));
    }

    public function test_settings_require_admin(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/v1/admin/settings')->assertForbidden();
    }
}
