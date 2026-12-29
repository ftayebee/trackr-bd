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
use App\Services\Payments\GatewayCredentials;
use App\Services\Runtime\AcmeCertificateIssuer;
use App\Services\Runtime\CertificateIssuer;
use App\Services\Runtime\ContainerProvisioner;
use App\Services\Runtime\Docker\DockerCli;
use App\Services\Runtime\DockerProvisioner;
use App\Services\Runtime\SimulatedCertificateIssuer;
use App\Services\Runtime\SimulatedProvisioner;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsFlowSender;
use App\Services\Sms\SmsSender;
use App\Services\Sms\UnconfiguredSmsSender;
use App\Services\Usage\InMemoryRequestLogSource;
use App\Services\Usage\InMemoryUsageSource;
use App\Services\Usage\RedisRequestLogSource;
use App\Services\Usage\RedisUsageSource;
use App\Services\Usage\RequestLogSource;
use App\Services\Usage\UsageSource;
use App\Support\PlatformEvents;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per app: it remembers the .env values that saved gateway keys replaced.
        $this->app->singleton(GatewayCredentials::class);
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

        // The key is saved in Admin → Settings. Without one: development writes the SMS to the log; production
        // says it could not be sent.
        $this->app->bind(SmsSender::class, fn ($app) => match (true) {
            Settings::get('followups.sms_api_key') !== '' => new SmsFlowSender(Settings::get('followups.sms_api_key'), config('services.smsflow.url')),
            $app->isProduction() => new UnconfiguredSmsSender,
            default => new LogSmsSender,
        });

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

        $this->applySavedSettings();
        // A queue worker boots once and runs for hours: pick up keys an admin saved since (settings are cached).
        Queue::before(fn () => $this->applySavedSettings());
        Queue::failing(fn (JobFailed $event) => $this->reportFailedEmail($event));
    }

    /** An email that ran out of tries (RetriesMail) reaches the admins' channels, with who missed it. */
    private function reportFailedEmail(JobFailed $event): void
    {
        // The job's display name is the notification's class; the command inside is what tells it apart.
        $data = $event->job->payload()['data'] ?? [];
        if (($data['commandName'] ?? null) !== SendQueuedNotifications::class) {
            return;
        }
        try {
            $command = unserialize($data['command']);
        } catch (\Throwable) {
            return;
        }
        if (! $command instanceof SendQueuedNotifications || ! in_array('mail', (array) $command->channels, true)) {
            return;
        }
        $notification = class_basename($command->notification);
        foreach ($command->notifiables as $notifiable) {
            $email = $notifiable->routeNotificationFor('mail', $command->notification);
            $email = is_array($email) ? array_key_first($email) ?? reset($email) : $email;
            PlatformEvents::fire('mail.failed', [
                'summary' => "{$notification} to {$email}",
                'email' => $email,
                'notification' => $notification,
                'error' => mb_substr($event->exception->getMessage(), 0, 500),
            ]);
        }
    }

    /**
     * SMTP settings and payment gateway keys saved in the admin panel override .env. Not while the config is being
     * cached (containers run config:cache on start): the saved values would be written to disk in plain text, as if
     * they came from .env, and removing one in the panel could no longer bring the .env value back.
     */
    public function applySavedSettings(): void
    {
        if ($this->app->runningConsoleCommand('config:cache', 'optimize')) {
            return;
        }
        try {
            Settings::applyRuntimeConfig();
        } catch (\Throwable) {
            // No settings table yet (fresh install, mid-migration): .env settings stand.
        }
    }
}
