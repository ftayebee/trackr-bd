<?php

namespace Tests\Feature;

use App\Enums\ContainerStatus;
use App\Jobs\ProvisionContainerJob;
use App\Jobs\WarmPreviewCertificateJob;
use App\Models\Container;
use App\Services\Gateway\GatewayCerts;
use App\Services\Gateway\InMemoryGatewayCerts;
use App\Services\Gateway\TlsProbe;
use App\Services\Runtime\ContainerProvisioner;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use RuntimeException;
use Tests\Support\FakeDocker;
use Tests\TestCase;

/** The preview host's certificate exists before anyone opens GTM Preview. */
class PreviewCertificateTest extends TestCase
{
    private FakeDocker $docker;

    private InMemoryGatewayCerts $certs;

    private TlsProbe $probe;

    protected function setUp(): void
    {
        parent::setUp();
        config(['platform.provisioner' => 'docker', 'platform.cert_issuer' => 'acme', 'platform.docker.ready_timeout' => 5]);
        $this->app->forgetInstance(ContainerProvisioner::class);
        $this->app->instance(GatewayCerts::class, $this->certs = new InMemoryGatewayCerts);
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
        $this->docker = FakeDocker::install();
        Sleep::fake(syncWithCarbon: true);
        Http::fake(['127.0.0.1:*/healthz' => Http::response('ok')]);
        Queue::fake([WarmPreviewCertificateJob::class]);
    }

    private function provisioned(): Container
    {
        [, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->forceFill(['gtm_config' => self::CONFIG, 'gtm_container_id' => 'GTM-TEST1234', 'status' => ContainerStatus::Provisioning])->save();
        (new ProvisionContainerJob($container->fresh()))->handle(app(ContainerProvisioner::class));

        return $container->fresh();
    }

    private function certificate(Container $container, int $days): void
    {
        $this->certs->entries[$container->previewHost()] = [
            'current' => ['issuer' => 'Test CA', 'not_after' => now()->addDays($days)->toIso8601String(), 'serial' => '1'],
            'last_attempt' => ['ok' => true, 'renewal' => false, 'at' => now()->toIso8601String()],
        ];
    }

    private function warm(Container $container): void
    {
        (new WarmPreviewCertificateJob($container->id))->handle($this->certs, $this->probe);
    }

    public function test_provisioning_requests_the_preview_certificate(): void
    {
        $container = $this->provisioned();

        Queue::assertPushed(WarmPreviewCertificateJob::class, fn ($job) => $job->containerId === $container->id && $job->queue === 'dns');
    }

    public function test_nothing_is_requested_without_a_preview_server_or_without_acme(): void
    {
        [, $workspace] = $this->userWithWorkspace();
        $container = $this->makeContainer($workspace);
        $container->forceFill(['gtm_config' => self::CONFIG, 'gtm_container_id' => 'GTM-TEST1234', 'status' => ContainerStatus::Provisioning])->save();
        $this->docker->failRunFor = ["trackr-{$container->public_id}-preview"];
        (new ProvisionContainerJob($container->fresh()))->handle(app(ContainerProvisioner::class));

        config(['platform.cert_issuer' => 'simulated']);
        $this->provisioned();

        Queue::assertNothingPushed();
    }

    public function test_ensure_preview_repairs_containers_that_never_got_one(): void
    {
        $container = $this->provisioned();
        Queue::fake([WarmPreviewCertificateJob::class]);

        $this->artisan('containers:ensure-preview')->assertSuccessful();
        Queue::assertPushed(WarmPreviewCertificateJob::class, 1);

        // A preview host nobody has opened for months must be renewed too.
        Queue::fake([WarmPreviewCertificateJob::class]);
        $this->certificate($container, 80);
        $this->artisan('containers:ensure-preview')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->certificate($container, 20);
        $this->artisan('containers:ensure-preview')->assertSuccessful();
        Queue::assertPushed(WarmPreviewCertificateJob::class, 1);
    }

    public function test_a_refused_host_is_left_alone_for_an_hour(): void
    {
        $container = $this->provisioned();
        Queue::fake([WarmPreviewCertificateJob::class]);
        $this->certs->entries[$container->previewHost()] = [
            'current' => null,
            'last_attempt' => ['ok' => false, 'renewal' => false, 'error' => 'dns', 'at' => now()->toIso8601String()],
        ];

        $this->artisan('containers:ensure-preview')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->travel(61)->minutes();
        $this->artisan('containers:ensure-preview')->assertSuccessful();
        Queue::assertPushed(WarmPreviewCertificateJob::class, 1);
    }

    public function test_the_job_makes_a_handshake_for_the_preview_host(): void
    {
        $container = $this->provisioned();
        $this->probe->presents = ['issuer' => 'Test CA', 'not_after' => now()->addDays(90)->toIso8601String(), 'serial' => '1'];

        $this->warm($container);

        $this->assertSame([$container->previewHost()], $this->probe->hosts);
    }

    public function test_the_job_retries_while_issuing_and_stops_on_a_refusal(): void
    {
        $container = $this->provisioned();
        $retried = false;
        try {
            $this->warm($container);
        } catch (RuntimeException) {
            $retried = true;
        }
        $this->assertTrue($retried, 'a certificate still being issued is retried');

        // An old refusal is not this attempt's result; a new one is.
        $entry = fn ($at) => ['current' => null, 'last_attempt' => ['ok' => false, 'renewal' => false, 'error' => 'refused', 'at' => $at->toIso8601String()]];
        $this->certs->entries[$container->previewHost()] = $entry(now()->addSecond());
        $this->warm($container);
        $this->certs->entries[$container->previewHost()] = $entry(now()->subHours(2));
        $this->expectException(RuntimeException::class);
        $this->warm($container);
    }

    public function test_the_job_skips_a_container_that_is_no_longer_running(): void
    {
        $container = $this->provisioned();
        $container->forceFill(['status' => ContainerStatus::Paused])->save();

        $this->warm($container);

        $this->assertSame([], $this->probe->hosts);
    }
}
