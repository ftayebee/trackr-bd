<?php

namespace Database\Seeders;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Enums\WorkspaceRole;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Domain;
use App\Models\Plan;
use App\Models\Region;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;

/**
 * Local-only "Example Store" data for the marketing screenshots
 * (web/scripts/capture-screens.ts). Idempotent. Rows are written with explicit
 * statuses and model events off, so no DNS or provisioning job is dispatched.
 * Needs CatalogSeeder (regions and plans). Built-in hostnames come from TRACKING_BASE_DOMAIN
 * at seed time; use trk.example.com for screenshots so every host shown is reserved. Credentials are in api/README.md.
 */
class MarketingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('MarketingDemoSeeder writes demo data and must not run in production.');
        }

        Container::withoutEvents(fn () => Domain::withoutEvents(fn () => $this->seed()));
    }

    private function seed(): void
    {
        $owner = User::firstOrCreate(
            ['email' => 'marketing@trackr.test'],
            ['name' => 'Maya Rahman', 'password' => 'password'],
        );

        $workspace = Workspace::firstOrCreate(['name' => 'Example Store', 'owner_id' => $owner->id]);
        $workspace->addMember($owner, WorkspaceRole::Owner);
        $owner->forceFill(['current_workspace_id' => $workspace->id])->save();

        $team = [
            ['Tariq Ahmed', 'tariq@example.com', WorkspaceRole::Admin, true],
            ['Nadia Islam', 'nadia@example.com', WorkspaceRole::Developer, true],
            ['Sam Carter', 'sam@example.com', WorkspaceRole::Billing, true],
            ['Lena Fischer', 'lena@example.com', WorkspaceRole::Viewer, false],
        ];
        foreach ($team as [$name, $email, $role, $twoFactor]) {
            $user = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password']);
            if ($twoFactor && $user->two_factor_secret === null) {
                // Display-only: the Team page shows "no 2FA" for members without it. The owner stays without
                // 2FA so the capture script can sign in with a password alone.
                $user->forceFill(['two_factor_secret' => encrypt('DEMOONLYSECRET234'), 'two_factor_confirmed_at' => now()])->save();
            }
            $user->forceFill(['current_workspace_id' => $workspace->id])->save();
            $workspace->addMember($user, $role);
        }

        $web = $this->container($workspace, 'Example Store (web)', 'eu', 'pro', 'GTM-WEB12345');
        $this->domain($web, $web->builtinHost(), 'builtin', DomainStatus::Active);
        $this->domain($web, 'data.example.com', 'custom', DomainStatus::Active, ['verified_at' => now()->subDays(6), 'cert_expires_at' => now()->addDays(84)]);

        $landing = $this->container($workspace, 'Example Store (landing)', 'usw', 'free', 'GTM-LAND1234');
        $this->domain($landing, $landing->builtinHost(), 'builtin', DomainStatus::Active);
        $this->domain($landing, 'track.example.org', 'custom', DomainStatus::ProxiedDetected, [
            'status_reason' => 'The record resolves to a proxy, not to Trackr. Switch the record to DNS only.',
            'check_attempts' => 3,
            'last_checked_at' => now()->subMinutes(4),
            'next_check_at' => now()->addMinutes(10),
        ]);

        $this->activity($workspace, $owner, $web, $landing);
    }

    private function container(Workspace $workspace, string $name, string $region, string $plan, string $gtmId): Container
    {
        $container = Container::firstOrNew(['workspace_id' => $workspace->id, 'name' => $name]);
        // Model events are off, so the creating hook that assigns public_id does not run.
        $container->public_id ??= Container::newPublicId();
        $container->fill([
            'region_id' => Region::where('code', $region)->firstOrFail()->id,
            'plan_id' => Plan::where('code', $plan)->firstOrFail()->id,
            'status' => ContainerStatus::Running,
            'gtm_container_id' => $gtmId,
            'limit_state' => 'ok',
            'provisioned_at' => now()->subDays(7),
        ])->save();
        // A real key, so the container page shows its hint. Only the hash and last four characters are kept.
        if ($container->api_key_hash === null) {
            $container->rotateApiKey();
        }

        return $container->load('region');
    }

    private function domain(Container $container, string $host, string $kind, DomainStatus $status, array $extra = []): void
    {
        Domain::updateOrCreate(['host' => $host], [
            'container_id' => $container->id,
            'kind' => $kind,
            'record_type' => 'cname',
            'expected_target' => $container->region->ingress_host,
            'status' => $status,
        ] + $extra);
    }

    private function activity(Workspace $workspace, User $owner, Container $web, Container $landing): void
    {
        if (AuditLog::where('workspace_id', $workspace->id)->exists()) {
            return;
        }
        $entries = [
            [9, 'workspace.created', $owner, ['name' => $workspace->name]],
            [8, 'container.created', $owner, ['name' => $web->name]],
            [8, 'member.invited', $owner, ['email' => 'tariq@example.com']],
            [7, 'domain.added', $owner, ['host' => 'data.example.com']],
            [6, 'container.config_updated', User::where('email', 'nadia@example.com')->first(), ['gtm_container_id' => 'GTM-WEB12345']],
            [3, 'container.created', $owner, ['name' => $landing->name]],
            [2, 'domain.added', User::where('email', 'tariq@example.com')->first(), ['host' => 'track.example.org']],
        ];
        foreach ($entries as [$days, $action, $actor, $props]) {
            AuditLog::create([
                'workspace_id' => $workspace->id, 'actor_id' => $actor->id, 'action' => $action,
                'properties' => $props, 'created_at' => now()->subDays($days),
            ]);
        }
    }
}
