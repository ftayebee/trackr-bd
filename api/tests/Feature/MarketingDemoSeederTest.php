<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\MarketingDemoSeeder;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MarketingDemoSeederTest extends TestCase
{
    public function test_seeds_the_example_store_idempotently_without_dispatching_jobs(): void
    {
        Queue::fake();

        $this->seed(MarketingDemoSeeder::class);
        $this->seed(MarketingDemoSeeder::class);

        $this->assertSame(1, Workspace::where('name', 'Example Store')->count());
        $workspace = Workspace::where('name', 'Example Store')->firstOrFail();

        $this->assertSame(2, $workspace->containers()->count());
        $this->assertSame(0, $workspace->containers()->whereNull('api_key_hint')->count());
        $this->assertSame('active', Domain::where('host', 'data.example.com')->firstOrFail()->status->value);
        $this->assertSame('proxied_detected', Domain::where('host', 'track.example.org')->firstOrFail()->status->value);
        $this->assertSame(1, Domain::where('kind', 'builtin')->whereHas('container', fn ($q) => $q->where('name', 'Example Store (web)'))->count());

        $roles = $workspace->members()->get()->map(fn ($m) => $m->pivot->role)->sort()->values()->all();
        $this->assertSame(['admin', 'billing', 'developer', 'owner', 'viewer'], $roles);
        $this->assertSame('marketing@trackr.test', $workspace->owner->email);

        Queue::assertNothingPushed();

        $withTwoFactor = User::all()->filter->hasTwoFactorEnabled()->pluck('email')->sort()->values()->all();
        $this->assertSame(['nadia@example.com', 'sam@example.com', 'tariq@example.com'], $withTwoFactor);
    }

    public function test_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(\RuntimeException::class);
        (new MarketingDemoSeeder)->run();
    }
}
