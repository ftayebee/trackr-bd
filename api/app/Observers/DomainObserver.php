<?php

namespace App\Observers;

use App\Models\Domain;
use App\Services\DomainLimits;
use App\Services\Gateway\GatewayRoutes;

/** Keeps the gateway's host map in step with domain verification. */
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
        if ($domain->wasChanged('host') && ($old = $domain->getOriginal('host'))) {
            $this->routes->forgetHost($old);
        }
        GatewayRoutes::routable($domain) ? $this->publish($domain) : $this->routes->forgetHost($domain->host);
    }

    public function deleted(Domain $domain): void
    {
        $this->routes->forgetHost($domain->host);
        // Removing a domain may bring an over-limit container back within its plan.
        $container = $domain->container;
        if ($domain->kind === 'custom' && $container && $container->domains_grace_until) {
            app(DomainLimits::class)->check($container);
        }
    }

    private function publish(Domain $domain): void
    {
        if ($domain->container) { // null once the container is soft-deleted
            $this->routes->publishContainer($domain->container);
        }
    }
}
