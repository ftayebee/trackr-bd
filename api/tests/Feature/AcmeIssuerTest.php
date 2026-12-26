<?php

namespace Tests\Feature;

use App\Enums\ContainerMoveStatus;
use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Jobs\WarmUpCertificateJob;
use App\Models\Container;
use App\Models\ContainerMove;
use App\Models\Domain;
use App\Notifications\DomainStatusChanged;
use App\Services\Dns\ResolverPool;
use App\Services\Gateway\GatewayCerts;
use App\Services\Gateway\InMemoryGatewayCerts;
use App\Services\Gateway\InMemoryRouteBus;
use App\Services\Gateway\RouteBus;
use App\Services\Gateway\TlsProbe;
use App\Services\Runtime\CertificateIssuer;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AcmeIssuerTest extends TestCase
{
    private const HOST = 'track.shop.localhost';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'platform.cert_issuer' => 'acme',
            'platform.dns.resolvers' => ['local'],
        ]);
        $this->app->forgetInstance(CertificateIssuer::class);
        $this->app->forgetInstance(ResolverPool::class);
        $this->app->instance(GatewayCerts::class, new InMemoryGatewayCerts);
        $this->app->instance(TlsProbe::class, $this->probe = new class extends TlsProbe
        {
            public ?array $presents = null;

            public array $hosts = [];

            public function __construct() {}

            public function handshake(string $host): ?array
            {
                $this->hosts[] = $host;

                return $this->presents;
            }
        });
    }

    private TlsProbe $probe;

    private function certs(): InMemoryGatewayCerts
    {
        return app(GatewayCerts::class);
    }

    private function bus(): InMemoryRouteBus
    {
        return app(RouteBus::class);
    }

    private function domain(string $status = 'issuing'): Domain
    {
        [, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);

        return $container->domains()->create([
            'host' => self::HOST, 'kind' => 'custom', 'expected_target' => 'eu.trk.example.io', 'status' => $status,
        ]);
    }

    private function inHours(int $hours): string
    {
        return now()->addHours($hours)->utc()->format('Y-m-d\TH:i:s\Z');
    }

    private function valid(?string $notAfter = null, array $lastAttempt = ['ok' => true, 'renewal' => false]): array
    {
        $notAfter ??= $this->inHours(1);

        return [
            'current' => ['issuer' => 'Pebble Intermediate CA 45556f', 'not_after' => $notAfter, 'serial' => 'abc'],
            'last_attempt' => $lastAttempt + ['at' => '2026-12-12T14:00:00Z'],
        ];
    }

    private function warm(Domain $domain, bool $rewarm = false): void
    {
        app()->call([new WarmUpCertificateJob($domain->id, $rewarm), 'handle']);
    }

    public function test_issue_sets_issuing_publishes_and_dispatches_warmup(): void
    {
        Queue::fake();
        [$user, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $this->actingAs($user);
        $id = $this->postJson("/api/v1/containers/{$container->id}/domains", ['host' => self::HOST])->json('data.id');

        $this->postJson("/api/v1/domains/{$id}/simulate-dns", ['action' => 'correct_cname'])
            ->assertOk()
            ->assertJsonPath('data.status', 'issuing');

        $route = $this->bus()->routes[self::HOST];
        $this->assertSame(['allow', 'issuing'], [$route['tls'], $route['domain_state']]);
        Queue::assertPushed(WarmUpCertificateJob::class, fn ($job) => $job->domainId === $id && $job->rewarm === false);
        $this->assertFalse(app(CertificateIssuer::class)->isSimulated());
    }

    public function test_valid_cert_makes_domain_active_with_expiry_and_issuer(): void
    {
        $domain = $this->domain();
        $this->certs()->entries[self::HOST] = $this->valid($notAfter = $this->inHours(1));

        $this->warm($domain);

        $domain->refresh();
        $this->assertSame(DomainStatus::Active, $domain->status);
        $this->assertSame($notAfter, $domain->cert_expires_at->utc()->format('Y-m-d\TH:i:s\Z'));
        $this->assertSame('Pebble Intermediate CA 45556f', $domain->observed['certificate']['issuer']);
        $this->assertSame('active', $this->bus()->routes[self::HOST]['domain_state']);
        $this->assertSame([self::HOST], $this->probe->hosts, 'the warm-up makes a TLS handshake with the host as SNI');
    }

    public function test_failed_cert_is_acme_failed_with_ca_error_and_route_forgotten(): void
    {
        $domain = $this->domain();
        $this->certs()->entries[self::HOST] = ['current' => null, 'last_attempt' => ['ok' => false, 'renewal' => false, 'error' => 'urn:ietf:params:acme:error:connection: no route to host', 'at' => 'x']];

        $this->warm($domain);

        $domain->refresh();
        $this->assertSame(DomainStatus::AcmeFailed, $domain->status);
        $this->assertStringContainsString('no route to host', $domain->status_reason);
        $this->assertArrayNotHasKey(self::HOST, $this->bus()->routes);
    }

    public function test_no_result_after_retries_is_not_issued_in_time(): void
    {
        $domain = $this->domain();

        try {
            $this->warm($domain);
            $this->fail('handle() must throw so the queue retries');
        } catch (RuntimeException) {
        }
        $this->assertSame(DomainStatus::Issuing, $domain->fresh()->status, 'still waiting between retries');

        (new WarmUpCertificateJob($domain->id))->failed(new RuntimeException('not yet'));

        $domain->refresh();
        $this->assertSame(DomainStatus::AcmeFailed, $domain->status);
        $this->assertSame('The certificate was not issued in time.', $domain->status_reason);
        $this->assertSame(8, (new WarmUpCertificateJob($domain->id))->tries);
    }

    public function test_stale_failure_is_cleared_before_warmup(): void
    {
        Queue::fake();
        $domain = $this->domain();
        $this->certs()->entries[self::HOST] = ['current' => null, 'last_attempt' => ['ok' => false, 'error' => 'old failure']];

        app(CertificateIssuer::class)->issue($domain);

        $this->assertNull($this->certs()->get(self::HOST));
        Queue::assertPushed(WarmUpCertificateJob::class);
    }

    public function test_returning_domain_with_still_valid_certificate_becomes_active(): void
    {
        // Found end-to-end: the gateway serves a stored certificate from cache and records
        // nothing new, so clearing gw:certs on issue left the warm-up waiting until timeout.
        Queue::fake();
        $domain = $this->domain();
        $this->certs()->entries[self::HOST] = $this->valid($notAfter = $this->inHours(1));

        app(CertificateIssuer::class)->issue($domain);
        $this->warm($domain);

        $domain->refresh();
        $this->assertSame(DomainStatus::Active, $domain->status);
        $this->assertSame($notAfter, $domain->observed['certificate']['not_after']);
    }

    public function test_certificate_seen_in_handshake_activates_without_gw_certs_record(): void
    {
        // gw:certs can lose a host (an earlier clear, a flush) while the gateway still serves
        // the stored certificate without a new event. The handshake itself is the evidence.
        $domain = $this->domain();
        $this->probe->presents = ['issuer' => 'Pebble Intermediate CA 45556f', 'not_after' => $notAfter = $this->inHours(1)];

        $this->warm($domain);

        $domain->refresh();
        $this->assertSame(DomainStatus::Active, $domain->status);
        $this->assertSame($notAfter, $domain->observed['certificate']['not_after']);
    }

    public function test_expired_stored_certificate_is_cleared_before_warmup(): void
    {
        Queue::fake();
        $domain = $this->domain();
        $this->certs()->entries[self::HOST] = $this->valid(now()->subMinute()->utc()->format('Y-m-d\TH:i:s\Z'));

        app(CertificateIssuer::class)->issue($domain);

        $this->assertNull($this->certs()->get(self::HOST));
    }

    public function test_valid_certificate_with_failed_renewal_still_activates(): void
    {
        $domain = $this->domain();
        $this->certs()->entries[self::HOST] = $this->valid(null, ['ok' => false, 'renewal' => true, 'error' => 'rateLimited']);

        $this->warm($domain);

        $domain->refresh();
        $this->assertSame(DomainStatus::Active, $domain->status);
        $this->assertSame('rateLimited', $domain->observed['certificate']['renewal_error']);
    }

    /** A paused container's domain, waiting for its new address after a region move, with a certificate from before it. */
    private function domainWaitingOnMove(array $lastAttempt = ['ok' => true, 'renewal' => false]): Domain
    {
        $domain = $this->domain();
        $domain->container->forceFill(['status' => ContainerStatus::Paused])->saveQuietly();
        $move = ContainerMove::factory()->for($domain->container)->status(ContainerMoveStatus::AwaitingDns)->create();
        $domain->forceFill(['container_move_id' => $move->id])->saveQuietly();
        $this->certs()->entries[self::HOST] = $this->valid(null, $lastAttempt);

        return $domain;
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function storedCertificates(): array
    {
        return [
            'healthy' => [['ok' => true, 'renewal' => false]],
            'last renewal failed' => [['ok' => false, 'renewal' => true, 'error' => 'rateLimited']],
        ];
    }

    #[DataProvider('storedCertificates')]
    public function test_moved_domain_is_retried_while_the_handshake_fails_despite_a_stored_certificate(array $lastAttempt): void
    {
        $domain = $this->domainWaitingOnMove($lastAttempt);

        try {
            $this->warm($domain);
            $this->fail('handle() must throw so the queue retries');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString(self::HOST, $e->getMessage());
        }

        $this->assertSame(DomainStatus::Issuing, $domain->fresh()->status);
        $this->assertSame(ContainerMoveStatus::AwaitingDns, ContainerMove::sole()->status);
        $this->actingAs($domain->container->workspace->owner)->getJson("/api/v1/containers/{$domain->container_id}")
            ->assertJsonPath('data.resume_blocked', 'dns_pending')->assertJsonPath('data.can_resume', false);

        (new WarmUpCertificateJob($domain->id))->failed(new RuntimeException('not yet'));
        $this->assertSame(DomainStatus::AcmeFailed, $domain->fresh()->status);
        $this->assertSame('dns_pending', $domain->container->fresh()->resumeBlocked());
    }

    public function test_moved_domain_becomes_active_and_completes_the_move_after_a_handshake(): void
    {
        $domain = $this->domainWaitingOnMove();
        $this->probe->presents = ['issuer' => 'Pebble Intermediate CA 45556f', 'not_after' => $this->inHours(1)];

        $this->warm($domain);

        $this->assertSame(DomainStatus::Active, $domain->fresh()->status);
        $this->assertSame(ContainerMoveStatus::Completed, ContainerMove::sole()->status);
        $this->assertNull($domain->container->fresh()->resumeBlocked());
    }

    public function test_check_updates_expiry_after_renewal(): void
    {
        $domain = $this->domain('active');
        $domain->forceFill(['cert_expires_at' => '2026-12-12 09:00:00'])->save();
        $this->certs()->entries[self::HOST] = $this->valid($renewed = $this->inHours(2), ['ok' => true, 'renewal' => true]);

        $this->artisan('certificates:check')->assertSuccessful();

        $domain->refresh();
        $this->assertSame(DomainStatus::Active, $domain->status);
        $this->assertSame($renewed, $domain->cert_expires_at->utc()->format('Y-m-d\TH:i:s\Z'));
        $this->assertSame($renewed, $domain->observed['certificate']['not_after']);
    }

    public function test_renewal_failure_keeps_active_with_renewal_error(): void
    {
        $domain = $this->domain('active');
        $this->certs()->entries[self::HOST] = $this->valid(null, ['ok' => false, 'renewal' => true, 'error' => 'rateLimited']);

        $this->artisan('certificates:check')->assertSuccessful();

        $domain->refresh();
        $this->assertSame(DomainStatus::Active, $domain->status);
        $this->assertSame('rateLimited', $domain->observed['certificate']['renewal_error']);
        $this->assertArrayHasKey(self::HOST, $this->bus()->routes);
    }

    public function test_expired_current_becomes_acme_failed(): void
    {
        $domain = $this->domain('active');
        $this->certs()->entries[self::HOST] = $this->valid(now()->subMinute()->utc()->format('Y-m-d\TH:i:s\Z'), ['ok' => false, 'renewal' => true, 'error' => 'boom']);

        $this->artisan('certificates:check')->assertSuccessful();

        $domain->refresh();
        $this->assertSame(DomainStatus::AcmeFailed, $domain->status);
        $this->assertStringContainsString('expired', $domain->status_reason);
        $this->assertArrayNotHasKey(self::HOST, $this->bus()->routes);
    }

    public function test_expired_certificate_notifies_the_workspace(): void
    {
        // Review finding 3: the expiry stops tracking (the route is removed), so the
        // workspace must hear about it, as with a failed first issuance.
        Notification::fake();
        $domain = $this->domain('active');
        $this->certs()->entries[self::HOST] = $this->valid(now()->subMinute()->utc()->format('Y-m-d\TH:i:s\Z'), ['ok' => false, 'renewal' => true, 'error' => 'boom']);

        $this->artisan('certificates:check')->assertSuccessful();

        Notification::assertSentTo($domain->container->workspace->owner, DomainStatusChanged::class);
    }

    public function test_reset_rewarms_without_changing_status(): void
    {
        Queue::fake();
        $domain = $this->domain('active');
        $this->certs()->entries[self::HOST] = $this->valid();

        $this->artisan('certificates:reset')->assertSuccessful();

        $this->assertSame(DomainStatus::Active, $domain->fresh()->status);
        $this->assertTrue($this->certs()->purged);
        Queue::assertPushed(WarmUpCertificateJob::class, fn ($job) => $job->domainId === $domain->id && $job->rewarm === true);

        // A re-warm updates the certificate and never leaves active, even on failure.
        $this->certs()->entries[self::HOST] = $this->valid($rewarmed = $this->inHours(3));
        $this->warm($domain->fresh(), rewarm: true);
        $this->assertSame($rewarmed, $domain->fresh()->observed['certificate']['not_after']);

        $this->certs()->entries[self::HOST] = ['current' => null, 'last_attempt' => ['ok' => false, 'error' => 'x']];
        $this->warm($domain->fresh(), rewarm: true);
        (new WarmUpCertificateJob($domain->id, true))->failed(new RuntimeException('x'));
        $this->assertSame(DomainStatus::Active, $domain->fresh()->status);
    }

    public function test_reset_publishes_tls_reset(): void
    {
        Queue::fake();
        $this->artisan('certificates:reset')->assertSuccessful();

        $this->assertContains('tls-reset', $this->bus()->published);
    }

    public function test_ca_error_with_pem_is_scrubbed_from_reason(): void
    {
        $domain = $this->domain();
        $this->certs()->entries[self::HOST] = ['current' => null, 'last_attempt' => ['ok' => false, 'error' => "bad: -----BEGIN CERTIFICATE-----\nMIIBsecret\n-----END CERTIFICATE----- end", 'at' => 'x']];

        $this->warm($domain);

        $reason = $domain->fresh()->status_reason;
        $this->assertStringNotContainsString('MIIB', $reason);
        $this->assertStringNotContainsString('BEGIN', $reason);
    }

    public function test_builtin_domains_are_never_warmed_or_checked(): void
    {
        Queue::fake();
        [, $workspace] = $this->userWithWorkspace();
        $container = Container::query()->find($this->makeContainer($workspace)->id);

        $this->artisan('certificates:reset')->assertSuccessful();
        $this->artisan('certificates:check')->assertSuccessful();

        Queue::assertNotPushed(WarmUpCertificateJob::class);
        $this->assertSame(DomainStatus::Active, $container->domains()->first()->status);
    }
}
