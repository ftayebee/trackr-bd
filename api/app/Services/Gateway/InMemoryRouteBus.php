<?php

namespace App\Services\Gateway;

use RuntimeException;

/** In-process bus for tests and for running without a gateway. */
final class InMemoryRouteBus implements RouteBus
{
    /** @var array<string, array> host => route */
    public array $routes = [];

    /** @var list<string> every message that would have gone to cfg:updates */
    public array $published = [];

    /** @var list<array{0: string, 1: array}> every put, in order */
    public array $puts = [];

    /** Simulate Redis being down. */
    public bool $failing = false;

    public bool $initialized = true;

    /** The schema version the last replaceAll() wrote. */
    public ?string $schema = null;

    private int $version = 0;

    public function put(string $host, array $route): void
    {
        $this->guard();
        $this->routes[$host] = $route + ['v' => ++$this->version];
        $this->puts[] = [$host, $this->routes[$host]];
        $this->published[] = $host;
    }

    public function forget(string $host): void
    {
        $this->guard();
        unset($this->routes[$host]);
        $this->published[] = $host;
    }

    public function replaceAll(array $routesByHost): void
    {
        $this->guard();
        $v = ++$this->version;
        $this->routes = array_map(fn ($r) => $r + ['v' => $v], $routesByHost);
        $this->published[] = '*';
        $this->initialized = true;
        $this->schema = self::SCHEMA;
    }

    public function publishControl(string $message): void
    {
        $this->guard();
        $this->published[] = $message;
    }

    public function isInitialized(): bool
    {
        $this->guard();

        return $this->initialized;
    }

    public function reset(): void
    {
        $this->routes = [];
        $this->published = [];
        $this->puts = [];
    }

    private function guard(): void
    {
        if ($this->failing) {
            throw new RuntimeException('Connection refused [tcp://127.0.0.1:6379]');
        }
    }
}
