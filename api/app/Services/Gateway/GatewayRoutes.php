<?php

namespace App\Services\Gateway;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Models\Container;
use App\Models\Domain;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turns database state into gateway routes. The database is the source of truth:
 * a failed publish is logged, not raised, and the next reconcile or
 * `php artisan gateway:sync` repairs Redis.
 */
class GatewayRoutes
{
    public function __construct(private readonly RouteBus $bus) {}

    /** The route every host of this container gets (without the bus version `v`). */
    public function routeFor(Container $container): array
    {
        $state = $container->status instanceof ContainerStatus ? $container->status->value : (string) $container->status;
        $port = $container->runtime['port'] ?? null;

        return [
            'container' => $container->public_id,
            'state' => $state,
            'limit_state' => $container->limit_state ?? 'ok',
            'upstream' => $state === ContainerStatus::Running->value && $port
                ? config('platform.docker.bind_host').':'.$port
                : '',
        ];
    }

    /** Hosts that route to this container: its built-in host and every active custom domain. */
    public function hostsFor(Container $container): array
    {
        return $container->domains()->get()
            ->filter(fn (Domain $d) => self::routable($d))
            ->pluck('host')->values()->all();
    }

    /**
     * Publish the container's current database state (never the caller's in-memory
     * copy, which may be stale). Does nothing for a deleted container.
     */
    public function publishContainer(Container $container): void
    {
        $fresh = Container::query()->find($container->id);
        if (! $fresh) {
            return;
        }
        $route = $this->routeFor($fresh);
        $this->attempt(function () use ($fresh, $route) {
            foreach ($this->hostsFor($fresh) as $host) {
                $this->bus->put($host, $route);
            }
        });
    }

    /** True when Redis still holds a map (false after a Redis restart or flush). */
    public function busInitialized(): bool
    {
        try {
            return $this->bus->isInitialized();
        } catch (Throwable) {
            return false;
        }
    }

    public function forgetHost(string $host): void
    {
        $this->attempt(fn () => $this->bus->forget($host));
    }

    /** Rebuild the whole bus from the database. Returns the number of hosts. */
    public function syncAll(): int
    {
        $routes = [];
        Container::query()->with('domains')->each(function (Container $container) use (&$routes) {
            $route = $this->routeFor($container);
            foreach ($container->domains as $domain) {
                if (self::routable($domain)) {
                    $routes[$domain->host] = $route;
                }
            }
        });
        $this->bus->replaceAll($routes);

        return count($routes);
    }

    public static function routable(Domain $domain): bool
    {
        return $domain->kind === 'builtin' || $domain->status === DomainStatus::Active;
    }

    private function attempt(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            Log::warning('Gateway bus unavailable; run `php artisan gateway:sync` once Redis is back.', ['error' => $e->getMessage()]);
        }
    }
}
