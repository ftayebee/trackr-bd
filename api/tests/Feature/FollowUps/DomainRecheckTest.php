<?php

namespace Tests\Feature\FollowUps;

use App\Enums\DomainStatus;
use App\Jobs\RecheckDomainJob;
use App\Models\Domain;
use App\Services\DomainHealth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DomainRecheckTest extends TestCase
{
    private const TARGET = 'eu.trk.example.io';

    private const GOOD = ['CNAME sst.shop.com' => [['CNAME', self::TARGET.'.']]];

    private function activeDomain(string $host = 'sst.shop.com', string $status = 'active'): Domain
    {
        [, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace, 'eu');

        return $container->domains()->create([
            'host' => $host, 'kind' => 'custom', 'record_type' => 'cname',
            'expected_target' => self::TARGET, 'status' => $status, 'verified_at' => now(),
        ])->fresh();
    }

    private function check(Domain $domain): Domain
    {
        app(DomainHealth::class)->check($domain->fresh());

        return $domain->fresh();
    }

    public function test_a_healthy_domain_stays_clear(): void
    {
        $this->fakeDns(self::GOOD);

        $domain = $this->check($this->activeDomain());

        $this->assertNull($domain->failing_since);
        $this->assertNull($domain->health_failed_at);
        $this->assertNotNull($domain->health_checked_at);
    }

    public function test_two_failed_checks_in_a_row_set_failing_since_to_the_first_failure(): void
    {
        $this->fakeDns([]);
        $domain = $this->activeDomain();

        $first = now()->startOfSecond();
        $this->travelTo($first);
        $domain = $this->check($domain);
        $this->assertNull($domain->failing_since);
        $this->assertTrue($first->eq($domain->health_failed_at));

        $this->travel(1)->hours();
        $domain = $this->check($domain);
        $this->assertTrue($first->eq($domain->failing_since));

        $this->travel(1)->hours();
        $domain = $this->check($domain);
        $this->assertTrue($first->eq($domain->failing_since));
        $this->assertSame(DomainStatus::Active, $domain->status);
    }

    public function test_a_record_pointing_elsewhere_counts_as_failed(): void
    {
        $this->fakeDns(['CNAME sst.shop.com' => [['CNAME', 'other.host.example.']]]);
        $domain = $this->activeDomain();

        $this->check($domain);
        $this->travel(1)->hours();

        $this->assertNotNull($this->check($domain)->failing_since);
    }

    public function test_restoring_the_record_clears_it(): void
    {
        $this->fakeDns([]);
        $domain = $this->activeDomain();
        $this->check($domain);
        $this->travel(1)->hours();
        $this->assertNotNull($this->check($domain)->failing_since);

        $this->fakeDns(self::GOOD);
        $this->travel(1)->hours();
        $domain = $this->check($domain);

        $this->assertNull($domain->failing_since);
        $this->assertNull($domain->health_failed_at);
    }

    public function test_one_failure_then_a_good_check_never_marks_it(): void
    {
        $this->fakeDns([]);
        $domain = $this->activeDomain();
        $this->check($domain);

        $this->fakeDns(self::GOOD);
        $this->travel(1)->hours();
        $this->check($domain);

        $this->fakeDns([]);
        $this->travel(1)->hours();
        $domain = $this->check($domain);

        $this->assertNull($domain->failing_since);
        $this->assertNotNull($domain->health_failed_at);
    }

    public function test_one_resolver_still_seeing_the_record_is_not_a_failure(): void
    {
        $this->fakeDns([], ['google' => self::GOOD]);
        $domain = $this->activeDomain();

        $this->check($domain);
        $this->travel(1)->hours();
        $domain = $this->check($domain);

        $this->assertNull($domain->failing_since);
        $this->assertNull($domain->health_failed_at);
    }

    public function test_resolvers_that_do_not_answer_change_nothing(): void
    {
        Http::fake(['cloudflare-dns.com/*' => Http::response('', 500), 'dns.google/*' => Http::response('', 500)]);
        $domain = $this->activeDomain();

        $this->check($domain);
        $this->travel(1)->hours();
        $domain = $this->check($domain);

        $this->assertNull($domain->failing_since);
        $this->assertNull($domain->health_failed_at);
        $this->assertNotNull($domain->health_checked_at);
    }

    public function test_a_proxied_answer_changes_nothing(): void
    {
        $this->fakeDns(['A sst.shop.com' => [['A', '104.16.1.1']]]);
        $domain = $this->activeDomain();

        $this->check($domain);
        $this->travel(1)->hours();
        $domain = $this->check($domain);

        $this->assertNull($domain->failing_since);
        $this->assertNull($domain->health_failed_at);
    }

    public function test_only_active_custom_domains_are_checked(): void
    {
        $this->fakeDns([]);
        $pending = $this->activeDomain('new.shop.com', 'pending_dns');

        $this->check($pending);
        $this->travel(1)->hours();

        $this->assertNull($this->check($pending)->health_checked_at);
    }

    public function test_the_command_queues_only_active_custom_domains(): void
    {
        Queue::fake();
        $active = $this->activeDomain();
        $this->activeDomain('new.shop.com', 'pending_dns');

        $this->artisan('domains:recheck-active')->assertSuccessful();

        Queue::assertPushed(RecheckDomainJob::class, 1);
        Queue::assertPushed(RecheckDomainJob::class, fn (RecheckDomainJob $job) => $job->domain->is($active));
    }
}
