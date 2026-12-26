<?php

namespace App\Services\Gateway;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Models\Container;
use App\Models\Domain;
use App\Services\Runtime\DockerProvisioner;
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
                ? DockerProvisioner::address($container->public_id, (int) $port)
                : '',
            'role' => 'tagging',
            // The platform switch turns the headers off everywhere without changing any container's own setting.
            'geo_headers' => $container->geo_headers && config('platform.geo_headers'),
        ];
    }

    /**
     * The route of the container's preview host, or null while it has none: the
     * tagging server must be routable and the preview server must have started.
     */
    public function previewRouteFor(Container $container, ?array $containerRoute = null): ?array
    {
        $route = $containerRoute ?? $this->routeFor($container);
        $previewPort = $container->runtime['preview_port'] ?? null;
        if ($route['upstream'] === '' || ! $previewPort) {
            return null;
        }
        unset($route['geo_headers']); // the tagging server calls the preview host, not a visitor

        return [
            ...$route,
            'upstream' => DockerProvisioner::previewAddress($container->public_id, (int) $previewPort),
            'role' => 'preview',
            'tls' => 'allow',
            'domain_state' => 'active',
        ];
    }

    /** The route for one host: the container's route plus the host's own TLS fields. */
    public function routeForDomain(Domain $domain, ?array $containerRoute = null): array
    {
        $issuing = $domain->kind !== 'builtin' && $domain->status === DomainStatus::Issuing;

        return ($containerRoute ?? $this->routeFor($domain->container)) + [
            'tls' => self::routable($domain) ? 'allow' : 'deny',
            'domain_state' => $issuing ? 'issuing' : 'active',
        ];
    }

    /** Hosts that route to this container: its built-in host and every issuing or active custom domain. */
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
            foreach ($fresh->domains()->get() as $domain) {
                if (self::routable($domain)) {
                    $this->bus->put($domain->host, $this->routeForDomain($domain, $route));
                }
            }
            $preview = $this->previewRouteFor($fresh, $route);
            $preview ? $this->bus->put($fresh->previewHost(), $preview) : $this->bus->forget($fresh->previewHost());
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
        Container::query()->with(['domains', 'region'])->each(function (Container $container) use (&$routes) {
            $route = $this->routeFor($container);
            foreach ($container->domains as $domain) {
                if (self::routable($domain)) {
                    $routes[$domain->host] = $this->routeForDomain($domain, $route);
                }
            }
            if ($preview = $this->previewRouteFor($container, $route)) {
                $routes[$container->previewHost()] = $preview;
            }
        });
        $this->bus->replaceAll($routes);

        return count($routes);
    }

    /** In the gateway's map (and allowed a certificate): built-in hosts, and custom domains being issued or active. */
    public static function routable(Domain $domain): bool
    {
        return $domain->kind === 'builtin' || in_array($domain->status, [DomainStatus::Issuing, DomainStatus::Active], true);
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
