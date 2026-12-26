<?php

namespace Tests;

use App\Models\Container;
use App\Models\Plan;
use App\Models\Region;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = CatalogSeeder::class;

    public const CONFIG = 'aWQ9R1RNLVRFU1QxMjM0JmVudj0xJmF1dGg9ZmFrZUF1dGhWYWx1ZQ=='; // id=GTM-TEST1234&env=1&auth=fakeAuthValue

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function userWithWorkspace(string $name = 'Ada Lovelace'): array
    {
        $user = User::factory()->create(['name' => $name]);
        $workspace = Workspace::createFor($user, "{$name}'s workspace");

        return [$user->fresh(), $workspace];
    }

    /** A platform admin with confirmed two-factor sign-in. */
    protected function platformAdmin(string $name = 'Root Admin'): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill([
            'is_admin' => true,
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => encrypt(json_encode(['aaaa-bbbb'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user->fresh();
    }

    /** Open regions the catalog seeds as retired, for a test about more than one active region. */
    protected function activateRegions(string ...$codes): void
    {
        Region::whereIn('code', $codes)->update(['active' => true]);
    }

    protected function makeContainer(Workspace $workspace, string $region = 'eu', string $plan = 'free'): Container
    {
        $region = Region::where('code', $region)->first();
        // The plan is the account's: every container of the workspace is on it.
        $planId = Plan::where('code', $plan)->first()->id;
        $workspace->forceFill(['plan_id' => $planId])->save();
        $workspace->containers()->update(['plan_id' => $planId]);
        $container = $workspace->containers()->create([
            'name' => 'Main site',
            'region_id' => $region->id,
            'plan_id' => $planId,
            'status' => 'awaiting_config',
        ]);
        $container->domains()->create([
            'host' => $container->builtinHost(), 'kind' => 'builtin',
            'expected_target' => $region->ingress_host, 'status' => 'active',
        ]);

        return $container;
    }

    /**
     * Fake both DoH resolvers. $zone maps "TYPE name" => list of [type, data] answer rows,
     * or 'NX' for NXDOMAIN. Per-resolver overrides go under the resolver name key.
     */
    private array $dnsZone = [];

    private array $dnsPerResolver = [];

    private bool $dnsFaked = false;

    protected function fakeDns(array $zone, array $perResolver = []): void
    {
        // Http::fake stubs stack (first match wins), so register once and swap the zone.
        $this->dnsZone = $zone;
        $this->dnsPerResolver = $perResolver;
        if ($this->dnsFaked) {
            return;
        }
        $this->dnsFaked = true;
        $codes = ['A' => 1, 'CNAME' => 5, 'AAAA' => 28, 'CAA' => 257];

        $respond = function (string $resolver) use ($codes) {
            return function ($request) use ($resolver, $codes) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);
                $key = strtoupper($q['type']).' '.$q['name'];
                $rows = $this->dnsPerResolver[$resolver][$key] ?? $this->dnsZone[$key] ?? [];

                if ($rows === 'NX') {
                    return Http::response(['Status' => 3]);
                }

                return Http::response(['Status' => 0, 'Answer' => array_map(
                    fn ($r) => ['name' => $q['name'].'.', 'type' => $codes[$r[0]], 'TTL' => 300, 'data' => $r[1]],
                    $rows,
                )]);
            };
        };

        Http::fake([
            'cloudflare-dns.com/*' => $respond('cloudflare'),
            'dns.google/*' => $respond('google'),
        ]);
    }
}
