<?php

namespace App\Services\Gateway;

/**
 * Write side of the gateway configuration bus (docs/05 §3.2, bus schema 1).
 * The Go gateway reads gw:routes and follows cfg:updates.
 */
interface RouteBus
{
    /** 2 adds per-host `tls` (allow|deny) and `domain_state` (active|issuing). */
    public const SCHEMA = '2';

    /** Write one host's route and notify gateways. */
    public function put(string $host, array $route): void;

    /** Remove one host and notify gateways. */
    public function forget(string $host): void;

    /** Replace every route at once (host => route) and tell gateways to reload. */
    public function replaceAll(array $routesByHost): void;

    /** Send a control message (e.g. "tls-reset") to every gateway on the update channel. */
    public function publishControl(string $message): void;

    /** False when the bus has never been written (e.g. Redis restarted empty). */
    public function isInitialized(): bool;
}
