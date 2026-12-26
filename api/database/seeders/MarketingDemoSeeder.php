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
use App\Services\Usage\LimitEvaluator;
use App\Services\Usage\UsageWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Local-only "Example Store" data for the marketing screenshots
 * (web/scripts/capture-screens.ts). Idempotent. Rows are written with explicit
 * statuses and model events off, so no DNS or provisioning job is dispatched.
 * Needs CatalogSeeder (regions and plans). Built-in hostnames come from TRACKING_BASE_DOMAIN
 * at seed time; use trk.example.com for screenshots so every host shown is reserved. Credentials are in api/README.md.
 * Both containers sit in the global region, so no screenshot names a data-centre city.
 *
 * The usage charts get 30 UTC days of hourly rows ending now. Every number comes from the day, the hour and the
 * container, so a re-run on the same day writes the same values. The account lands near 62% of its monthly limit
 * when seeded from about the 22nd of a month; earlier, the calendar month holds too few days to get there.
 */
class MarketingDemoSeeder extends Seeder
{
    private const DAYS = 30;

    /** Where this month's requests end up, as a share of the account's limit. */
    private const LIMIT_SHARE = 0.62;

    /** Relative traffic for each hour of the Bangladesh day (UTC+6): quiet at night, busiest in the evening. */
    private const HOUR_SHAPE = [14, 8, 5, 3, 3, 5, 10, 18, 28, 38, 46, 52, 55, 52, 50, 52, 56, 60, 66, 78, 92, 100, 72, 36];

    /** Events as a share of the hour's requests. Purchases and payment details are counted separately. */
    private const EVENT_SHARES = [
        'page_view' => 0.30,
        'user_engagement' => 0.17,
        'scroll' => 0.12,
        'session_start' => 0.09,
        'view_item' => 0.07,
        'add_to_cart' => 0.035,
        'first_visit' => 0.03,
        'begin_checkout' => 0.018,
        'view_cart' => 0.015,
        'search' => 0.012,
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('MarketingDemoSeeder writes demo data and must not run in production.');
        }

        Container::withoutEvents(fn () => Domain::withoutEvents(fn () => $this->seed()));
    }

    /**
     * The account is moved off Free, as two containers and a shop's traffic do not fit on it (and with events off no
     * plan was assigned); a paid plan already set is left alone. Two-factor secrets are display-only: the Team page
     * shows "no 2FA" for members without one. The owner stays without, so the capture script can sign in with a
     * password alone. The proxied domain is stored as DomainVerifier stores one: its message, and what the public
     * resolvers saw.
     */
    private function seed(): void
    {
        $owner = User::firstOrCreate(
            ['email' => 'marketing@trackr.test'],
            ['name' => 'Maya Rahman', 'password' => 'password'],
        );

        $workspace = Workspace::firstOrCreate(['name' => 'Example Store', 'owner_id' => $owner->id]);
        $workspace->addMember($owner, WorkspaceRole::Owner);
        if ($workspace->plan === null || $workspace->plan->isFree()) {
            $workspace->forceFill(['plan_id' => Plan::where('code', 'pro')->firstOrFail()->id])->save();
        }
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
                $user->forceFill(['two_factor_secret' => encrypt('DEMOONLYSECRET234'), 'two_factor_confirmed_at' => now()])->save();
            }
            $user->forceFill(['current_workspace_id' => $workspace->id])->save();
            $workspace->addMember($user, $role);
        }

        $web = $this->container($workspace, 'Example Store (web)', 'GTM-WEB12345');
        $this->domain($web, $web->builtinHost(), 'builtin', DomainStatus::Active);
        $this->domain($web, 'data.example.com', 'custom', DomainStatus::Active, ['verified_at' => now()->subDays(6), 'cert_expires_at' => now()->addDays(84)]);

        $landing = $this->container($workspace, 'Example Store (landing)', 'GTM-LAND1234');
        $this->domain($landing, $landing->builtinHost(), 'builtin', DomainStatus::Active);
        $this->domain($landing, 'track.example.org', 'custom', DomainStatus::ProxiedDetected, [
            'status_reason' => 'The record is proxied by Cloudflare (orange cloud). Set it to "DNS only" (grey cloud) so we can issue the certificate.',
            'observed' => ['resolvers' => [
                'cloudflare' => ['verdict' => 'proxied', 'a' => ['104.21.32.1', '172.67.128.1']],
                'google' => ['verdict' => 'proxied', 'a' => ['104.21.32.1', '172.67.128.1']],
            ]],
            'check_attempts' => 3,
            'last_checked_at' => now()->subMinutes(4),
            'next_check_at' => now()->addMinutes(10),
        ]);

        $this->activity($workspace, $owner, $web, $landing);
        $this->usage($workspace->refresh(), $web, $landing);
    }

    /**
     * Assigns the public_id itself, as model events are off and the creating hook does not run. The API key is a real
     * one, so the container page shows its hint; only the hash and last four characters are kept.
     */
    private function container(Workspace $workspace, string $name, string $gtmId): Container
    {
        $container = Container::firstOrNew(['workspace_id' => $workspace->id, 'name' => $name]);
        $container->public_id ??= Container::newPublicId();
        $container->fill([
            'region_id' => Region::where('code', 'global')->firstOrFail()->id,
            'plan_id' => $workspace->plan_id,
            'status' => ContainerStatus::Running,
            'gtm_container_id' => $gtmId,
            'limit_state' => 'ok',
            'provisioned_at' => now()->subDays(7),
        ])->save();
        if ($container->api_key_hash === null) {
            $container->rotateApiKey();
        }

        return $container->load('region');
    }

    /** A container has one built-in hostname, and it changes with the region: that row is updated, not added to. */
    private function domain(Container $container, string $host, string $kind, DomainStatus $status, array $extra = []): void
    {
        $key = $kind === 'builtin' ? ['container_id' => $container->id, 'kind' => $kind] : ['host' => $host];

        Domain::updateOrCreate($key, [
            'host' => $host,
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

    /**
     * Hourly requests and events for the charts, then the account's window figures from those rows. The demo
     * containers' old rows go first, so a run on a later day does not leave the days that fell out of the range, and
     * first_event_at follows the first seeded hour. Each shop is [container, relative traffic, purchases on an average
     * day]; $unit is requests per unit of weight, with a floor that keeps days at a believable size early in a month.
     */
    private function usage(Workspace $workspace, Container $web, Container $landing): void
    {
        $now = CarbonImmutable::now('UTC')->startOfHour();
        $first = $now->startOfDay()->subDays(self::DAYS - 1);
        [$windowStart, $windowEnd] = UsageWindow::for($workspace, $now);

        $shops = [[$web, 1.0, 30], [$landing, 0.25, 8]];

        $weights = [];
        $allWeight = 0.0;
        $windowWeight = 0.0;
        foreach ($shops as $shop => [, $traffic]) {
            for ($day = 0; $day < self::DAYS; $day++) {
                $date = $first->addDays($day);
                $weights[$shop][$day] = $traffic * $this->dayFactor($shop, $day, $date);
                $allWeight += $weights[$shop][$day];
                if ($date->gte($windowStart) && $date->lt($windowEnd)) {
                    $windowWeight += $weights[$shop][$day];
                }
            }
        }
        $unit = $workspace->requestLimit() * self::LIMIT_SHARE / max($windowWeight, $allWeight * 0.8);
        $shapeTotal = array_sum(self::HOUR_SHAPE);

        $requestRows = [];
        $eventRows = [];
        foreach ($shops as $shop => [$container, , $purchases]) {
            for ($hour = $first; $hour->lte($now); $hour = $hour->addHour()) {
                $day = (int) $first->diffInDays($hour);
                $localHour = ($hour->hour + 6) % 24;
                $requests = (int) floor($unit * $weights[$shop][$day] * self::HOUR_SHAPE[$localHour] / $shapeTotal);
                $requestRows[] = ['container_id' => $container->id, 'hour' => $hour, 'requests' => $requests];

                $dailyPurchases = (int) round($purchases * $this->dayFactor($shop, $day, $hour));
                $events = array_map(fn (float $share): int => (int) floor($requests * $share), self::EVENT_SHARES) + [
                    'purchase' => $this->hourPart($dailyPurchases, $hour->hour),
                    'add_payment_info' => $this->hourPart((int) round($dailyPurchases * 0.8), $hour->hour),
                ];
                foreach ($events as $event => $count) {
                    $eventRows[] = ['container_id' => $container->id, 'hour' => $hour, 'event' => $event, 'count' => $count];
                }
            }
            $container->forceFill([
                'first_request_at' => $container->first_request_at ?? $first,
                'first_event_at' => $first,
            ])->save();
        }

        foreach (['usage_hourly', 'usage_events_hourly'] as $table) {
            DB::table($table)->whereIn('container_id', [$web->id, $landing->id])->delete();
        }
        foreach (array_chunk($requestRows, 1000) as $chunk) {
            DB::table('usage_hourly')->upsert($chunk, ['container_id', 'hour'], ['requests']);
        }
        foreach (array_chunk($eventRows, 1000) as $chunk) {
            DB::table('usage_events_hourly')->upsert($chunk, ['container_id', 'hour', 'event'], ['count']);
        }

        app(LimitEvaluator::class)->evaluate($workspace);
    }

    /** How busy a day is: busier on Friday and Saturday, growing over the month, with a small fixed wobble. */
    private function dayFactor(int $shop, int $day, CarbonImmutable $date): float
    {
        $weekly = $date->isFriday() || $date->isSaturday() ? 1.2 : 0.95;
        $growth = 0.9 + 0.2 * $day / (self::DAYS - 1);
        $wobble = 1 + (($day * 7 + $shop * 3) % 11 - 5) / 100;

        return $weekly * $growth * $wobble;
    }

    /** A UTC hour's part of a day's total, following the hourly shape; the 24 parts add up to the total. */
    private function hourPart(int $total, int $utcHour): int
    {
        $before = 0;
        for ($hour = 0; $hour < $utcHour; $hour++) {
            $before += self::HOUR_SHAPE[($hour + 6) % 24];
        }
        $through = $before + self::HOUR_SHAPE[($utcHour + 6) % 24];
        $all = array_sum(self::HOUR_SHAPE);

        return intdiv($total * $through, $all) - intdiv($total * $before, $all);
    }
}
