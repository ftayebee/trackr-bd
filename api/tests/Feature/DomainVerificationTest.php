<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Notifications\DomainStatusChanged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainVerificationTest extends TestCase
{
    private const TARGET = 'eu.trk.example.io';

    private function setUpContainer(string $plan = 'free'): array
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace, 'eu', $plan);
        $this->actingAs($user);

        return [$user, $container];
    }

    public function test_correct_cname_goes_active_and_notifies(): void
    {
        Notification::fake();
        [$user, $container] = $this->setUpContainer();
        $this->fakeDns(['CNAME sst.shop.com' => [['CNAME', self::TARGET.'.']]]);

        $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'https://SST.shop.com/'])
            ->assertCreated()
            ->assertJsonPath('data.host', 'sst.shop.com')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.observed.resolvers.cloudflare.cname.0', self::TARGET)
            ->assertJsonPath('data.observed.certificate.issuer', 'simulated')
            ->assertJsonPath('data.warnings', []);

        $this->assertDatabaseCount('domain_checks', 2);
        Notification::assertSentTo($user, DomainStatusChanged::class);
    }

    /** @return array<string, array{0: ContainerStatus, 1: string}> */
    public static function activeMailWording(): array
    {
        $soon = 'It will receive tracking requests once Main site is running.';

        return [
            'running' => [ContainerStatus::Running, 'Tracking requests sent to it now reach Main site.'],
            'paused' => [ContainerStatus::Paused, 'Main site is paused, so tracking is off. It starts once you resume Main site from the Containers page.'],
            'provisioning' => [ContainerStatus::Provisioning, $soon],
            'awaiting config' => [ContainerStatus::AwaitingConfig, $soon],
            'error' => [ContainerStatus::Error, $soon],
            'disabled' => [ContainerStatus::Disabled, $soon],
        ];
    }

    #[DataProvider('activeMailWording')]
    public function test_the_active_mail_says_whether_tracking_reaches_the_container(ContainerStatus $status, string $sentence): void
    {
        [$user, $container] = $this->setUpContainer();
        $container->forceFill(['status' => $status])->saveQuietly();
        $domain = $container->domains()->create(['host' => 'sst.shop.com', 'kind' => 'custom', 'expected_target' => self::TARGET, 'status' => 'active']);

        $mail = (new DomainStatusChanged($domain->fresh()))->toMail($user);

        $this->assertSame('sst.shop.com is active', $mail->subject);
        $this->assertSame(["Good news: sst.shop.com is verified and serving HTTPS. {$sentence}"], $mail->introLines);
    }

    public function test_activation_records_domain_active(): void
    {
        [, $container] = $this->setUpContainer();
        $this->fakeDns(['CNAME sst.shop.com' => [['CNAME', self::TARGET.'.']]]);

        $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'sst.shop.com'])->assertCreated()
            ->assertJsonPath('data.status', 'active');

        $log = AuditLog::where('action', 'domain.active')->sole();
        $this->assertSame(['host' => 'sst.shop.com'], $log->properties);
        $this->assertSame($container->workspace_id, $log->workspace_id);
        $this->assertSame(1, AuditLog::where('action', 'domain.active')->count(), 'builtin domains record nothing');
    }

    public function test_acme_failure_records_certificate_failed(): void
    {
        [, $container] = $this->setUpContainer();
        $domain = $container->domains()->create(['host' => 'sst.shop.com', 'kind' => 'custom', 'expected_target' => self::TARGET, 'status' => 'issuing']);

        $domain->forceFill(['status' => DomainStatus::AcmeFailed, 'status_reason' => 'rate limited'])->save();
        $domain->forceFill(['status_reason' => 'still rate limited'])->save();

        $log = AuditLog::where('action', 'domain.certificate_failed')->sole();
        $this->assertSame(['host' => 'sst.shop.com'], $log->properties);
        $this->assertSame($container->workspace_id, $log->workspace_id);
    }

    public function test_missing_record_stays_pending_with_instructions(): void
    {
        [, $container] = $this->setUpContainer();
        $this->fakeDns(['CNAME data.shop.com' => [], 'A data.shop.com' => 'NX']);

        $res = $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'data.shop.com'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_dns')
            ->assertJsonPath('data.records.0.type', 'CNAME')
            ->assertJsonPath('data.records.0.value', self::TARGET);

        $this->assertStringContainsString('No record found yet', $res->json('data.status_reason'));
        $this->assertNotNull(Domain::where('host', 'data.shop.com')->first()->next_check_at);
    }

    public function test_wrong_target_reports_what_dns_returns(): void
    {
        [, $container] = $this->setUpContainer();
        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'usw.stape.io.']]]);

        $res = $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'data.shop.com'])
            ->assertJsonPath('data.status', 'dns_mismatch');
        $this->assertSame('Expected CNAME data.shop.com → eu.trk.example.io, but DNS returns usw.stape.io.', $res->json('data.status_reason'));
    }

    public function test_cloudflare_proxied_record_is_detected(): void
    {
        [, $container] = $this->setUpContainer();
        $this->fakeDns(['CNAME data.shop.com' => [], 'A data.shop.com' => [['A', '104.21.44.10'], ['A', '172.67.1.2']]]);

        $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'data.shop.com'])
            ->assertJsonPath('data.status', 'proxied_detected');
    }

    public function test_partial_propagation_waits(): void
    {
        [, $container] = $this->setUpContainer();
        $this->fakeDns(
            ['CNAME data.shop.com' => [['CNAME', self::TARGET]]],
            ['google' => ['CNAME data.shop.com' => [], 'A data.shop.com' => 'NX']],
        );

        $res = $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'data.shop.com'])
            ->assertJsonPath('data.status', 'pending_dns');
        $this->assertStringContainsString('found by cloudflare', $res->json('data.status_reason'));
    }

    public function test_caa_that_excludes_our_ca_blocks(): void
    {
        [, $container] = $this->setUpContainer();
        $this->fakeDns([
            'CNAME data.shop.com' => [['CNAME', self::TARGET]],
            'CAA shop.com' => [['CAA', '0 issue "digicert.com"']],
        ]);

        $res = $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'data.shop.com'])
            ->assertJsonPath('data.status', 'caa_blocked');
        $this->assertStringContainsString('letsencrypt.org', $res->json('data.status_reason'));
    }

    public function test_a_record_alternative_is_accepted(): void
    {
        [, $container] = $this->setUpContainer();
        $container->region->update(['ipv4' => '203.0.113.10']);
        $this->fakeDns(['A data.shop.com' => [['A', '203.0.113.10']]]);

        $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'data.shop.com', 'record_type' => 'a'])
            ->assertJsonPath('data.status', 'active');
    }

    public function test_resolver_outage_keeps_state_and_says_so(): void
    {
        [, $container] = $this->setUpContainer();
        Http::fake(['*' => Http::response('', 503)]);

        $res = $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'data.shop.com'])
            ->assertJsonPath('data.status', 'pending_dns');
        $this->assertStringContainsString('Could not reach any DNS resolver', $res->json('data.status_reason'));
    }

    public function test_host_validation_and_plan_limit(): void
    {
        [, $container] = $this->setUpContainer();
        $this->fakeDns([]);
        $url = "/api/v1/containers/{$container->id}/domains";

        $this->postJson($url, ['host' => 'shop.com'])->assertJsonValidationErrors(['host' => 'subdomain']);
        $this->postJson($url, ['host' => 'x.eu.trk.example.io'])->assertJsonValidationErrors('host');
        $this->postJson($url, ['host' => 'bad_host.shop.com'])->assertJsonValidationErrors('host');

        $this->postJson($url, ['host' => 'tracking.shop.com'])->assertCreated()
            ->assertJsonPath('data.warnings.0', fn ($w) => str_contains($w, 'Ad blockers'));

        // Free plan: 1 custom domain per container.
        $this->postJson($url, ['host' => 'sst.shop.com'])->assertJsonValidationErrors(['host' => 'Free plan']);
    }

    public function test_hostname_is_unique_across_containers(): void
    {
        [, $container] = $this->setUpContainer('pro');
        [$other, $otherWs] = $this->userWithWorkspace('Eve');
        $otherContainer = $this->makeContainer($otherWs);
        $this->fakeDns([]);

        $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'data.shop.com'])->assertCreated();
        $this->actingAs($other)->postJson("/api/v1/containers/{$otherContainer->id}/domains", ['host' => 'data.shop.com'])
            ->assertJsonValidationErrors(['host' => 'already connected']);
    }

    public function test_scheduler_rechecks_due_domains_and_expires_old_ones(): void
    {
        Notification::fake();
        [, $container] = $this->setUpContainer('plus'); // two custom domains
        $this->fakeDns(['A a.shop.com' => 'NX', 'A b.shop.com' => 'NX']);

        $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'a.shop.com']);
        $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'b.shop.com']);
        $a = Domain::where('host', 'a.shop.com')->first();
        $b = Domain::where('host', 'b.shop.com')->first();

        // a: due now and the record has appeared. b: out of time.
        $a->update(['next_check_at' => now()->subSecond()]);
        $b->update(['checks_started_at' => now()->subHours(73), 'next_check_at' => null]);
        $this->fakeDns(['CNAME a.shop.com' => [['CNAME', self::TARGET]], 'A b.shop.com' => 'NX']);

        $this->artisan('domains:check-due')->assertSuccessful();

        $this->assertSame('active', $a->fresh()->status->value);
        $this->assertSame('expired_unverified', $b->fresh()->status->value);

        // "Check now" restarts an expired domain's window.
        $this->postJson("/api/v1/domains/{$b->id}/verify")->assertOk()->assertJsonPath('data.status', 'pending_dns');
        $this->assertSame(1, $b->fresh()->check_attempts);
    }

    public function test_builtin_domain_cannot_be_deleted_or_verified(): void
    {
        [, $container] = $this->setUpContainer();
        $builtin = $container->domains()->first();

        $this->deleteJson("/api/v1/domains/{$builtin->id}")->assertForbidden();
        $this->postJson("/api/v1/domains/{$builtin->id}/verify")->assertUnprocessable();
    }

    public function test_checks_endpoint_lists_resolver_observations(): void
    {
        [, $container] = $this->setUpContainer();
        $this->fakeDns(['CNAME data.shop.com' => [['CNAME', 'wrong.example.net']]]);
        $id = $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => 'data.shop.com'])->json('data.id');

        $this->getJson("/api/v1/domains/{$id}/checks")->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.ok', false)
            ->assertJsonPath('data.0.answer.records.0.data', 'wrong.example.net');
    }
}
