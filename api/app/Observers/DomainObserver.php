<?php

namespace App\Observers;

use App\Enums\DomainStatus;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Services\ContainerMover;
use App\Services\DomainLimits;
use App\Services\Gateway\GatewayRoutes;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the gateway's host map in step with domain verification, logs the outcomes, and completes a region
 * move once its last domain is ready. Routes wait for the surrounding transaction to commit.
 */
class DomainObserver
{
    public function __construct(private readonly GatewayRoutes $routes) {}

    public function created(Domain $domain): void
    {
        if (GatewayRoutes::routable($domain)) {
            $this->publish($domain);
        }
    }

    public function updated(Domain $domain): void
    {
        if (! $domain->wasChanged(['status', 'host'])) {
            return;
        }
        if ($domain->wasChanged('status')) {
            $this->recordOutcome($domain);
        }
        if ($domain->wasChanged('host') && ($old = $domain->getOriginal('host'))) {
            $this->forget($old);
        }
        GatewayRoutes::routable($domain) ? $this->publish($domain) : $this->forget($domain->host);
        if (in_array($domain->status, [DomainStatus::Active, DomainStatus::OverLimit], true)) {
            $this->settleMove($domain);
        }
    }

    public function deleted(Domain $domain): void
    {
        $this->forget($domain->host);
        $this->settleMove($domain);
        // Removing a domain may bring an over-limit container back within its plan.
        $container = $domain->container;
        if ($domain->kind === 'custom' && $container && $container->domains_grace_until) {
            app(DomainLimits::class)->check($container);
        }
    }

    /** Activity log entries for the two outcomes a customer waits on: HTTPS ready, or HTTPS failed. */
    private function recordOutcome(Domain $domain): void
    {
        $action = match ($domain->status) {
            DomainStatus::Active => 'domain.active',
            DomainStatus::AcmeFailed => 'domain.certificate_failed',
            default => null,
        };
        if ($action === null || $domain->kind !== 'custom' || ! $domain->container) {
            return;
        }
        AuditLog::record($action, $domain, $domain->container->workspace, ['host' => $domain->host]);
    }

    private function publish(Domain $domain): void
    {
        if ($domain->container) { // null once the container is soft-deleted
            $container = $domain->container;
            DB::afterCommit(fn () => $this->routes->publishContainer($container));
        }
    }

    private function forget(string $host): void
    {
        DB::afterCommit(fn () => $this->routes->forgetHost($host));
    }

    private function settleMove(Domain $domain): void
    {
        if ($domain->kind === 'custom') {
            DB::afterCommit(fn () => app(ContainerMover::class)->settle($domain->container_id));
        }
    }
}
