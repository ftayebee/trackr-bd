<?php

namespace App\Providers;

use App\Services\Dns\ResolverPool;
use App\Services\Gateway\GatewayCerts;
use App\Services\Gateway\InMemoryGatewayCerts;
use App\Services\Gateway\InMemoryRouteBus;
use App\Services\Gateway\RedisGatewayCerts;
use App\Services\Gateway\RedisRouteBus;
use App\Services\Gateway\RouteBus;
use App\Services\Gateway\TlsProbe;
use App\Services\Runtime\AcmeCertificateIssuer;
use App\Services\Runtime\CertificateIssuer;
use App\Services\Runtime\ContainerProvisioner;
use App\Services\Runtime\Docker\DockerCli;
use App\Services\Runtime\DockerProvisioner;
use App\Services\Runtime\SimulatedCertificateIssuer;
use App\Services\Runtime\SimulatedProvisioner;
use App\Services\Usage\InMemoryRequestLogSource;
use App\Services\Usage\InMemoryUsageSource;
use App\Services\Usage\RedisRequestLogSource;
use App\Services\Usage\RedisUsageSource;
use App\Services\Usage\RequestLogSource;
use App\Services\Usage\UsageSource;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ResolverPool::class, fn () => ResolverPool::fromConfig());

        $this->app->singleton(RouteBus::class, fn () => match (config('platform.gateway.bus')) {
            'redis' => new RedisRouteBus(config('platform.gateway.connection')),
            'memory' => new InMemoryRouteBus,
            default => throw new InvalidArgumentException('Unknown gateway bus: '.config('platform.gateway.bus')),
        });
        $this->app->singleton(UsageSource::class, fn () => config('platform.gateway.bus') === 'redis'
            ? new RedisUsageSource(config('platform.gateway.connection'))
            : new InMemoryUsageSource);
        $this->app->singleton(RequestLogSource::class, fn () => config('platform.gateway.bus') === 'redis'
            ? new RedisRequestLogSource(config('platform.gateway.connection'))
            : new InMemoryRequestLogSource);
        $this->app->bind(TlsProbe::class, fn () => new TlsProbe(
            config('platform.tls.gateway_address'),
            (int) config('platform.tls.gateway_port'),
            config('platform.tls.ca_file'),
        ));
        $this->app->singleton(GatewayCerts::class, fn () => config('platform.gateway.bus') === 'redis'
            ? new RedisGatewayCerts(config('platform.gateway.connection'))
            : new InMemoryGatewayCerts);

        $this->app->bind(DockerCli::class, fn () => new DockerCli(config('platform.docker.binary')));

        $this->app->singleton(ContainerProvisioner::class, fn () => match (config('platform.provisioner')) {
            'simulated' => new SimulatedProvisioner,
            'docker' => $this->app->make(DockerProvisioner::class),
            default => throw new InvalidArgumentException('Unknown provisioner: '.config('platform.provisioner')),
        });

        $this->app->singleton(CertificateIssuer::class, fn () => match (config('platform.cert_issuer')) {
            'simulated' => new SimulatedCertificateIssuer,
            'acme' => new AcmeCertificateIssuer($this->app->make(GatewayCerts::class)),
            default => throw new InvalidArgumentException('Unknown certificate issuer: '.config('platform.cert_issuer')),
        });
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        // SMTP settings from Admin → Settings override .env once they are filled in.
        try {
            Settings::applyMailConfig();
        } catch (\Throwable) {
            // No settings table yet (fresh install, mid-migration): .env mail settings stand.
        }
    }
}
