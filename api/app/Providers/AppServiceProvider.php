<?php

namespace App\Providers;

use App\Services\Dns\ResolverPool;
use App\Services\Runtime\CertificateIssuer;
use App\Services\Runtime\ContainerProvisioner;
use App\Services\Runtime\SimulatedCertificateIssuer;
use App\Services\Runtime\SimulatedProvisioner;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ResolverPool::class, fn () => ResolverPool::fromConfig());

        $this->app->singleton(ContainerProvisioner::class, fn () => match (config('platform.provisioner')) {
            'simulated' => new SimulatedProvisioner,
            default => throw new InvalidArgumentException('Unknown provisioner: '.config('platform.provisioner')),
        });

        $this->app->singleton(CertificateIssuer::class, fn () => match (config('platform.cert_issuer')) {
            'simulated' => new SimulatedCertificateIssuer,
            default => throw new InvalidArgumentException('Unknown certificate issuer: '.config('platform.cert_issuer')),
        });
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        // Password reset links point at the Nuxt app, not a Laravel view.
        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('platform.frontend_url'), '/')
            .'/reset-password?token='.$token.'&email='.urlencode($user->email));
    }
}
