<?php

namespace App\Services\Gateway;

/**
 * Read side of gw:certs, where the gateway records each host's issuance result:
 * {"current": {"issuer","not_after","serial"}|null, "last_attempt": {"ok","renewal","error","at"}}.
 */
interface GatewayCerts
{
    public function get(string $host): ?array;

    public function forget(string $host): void;

    /** Remove every certificate status and the gateway's stored certificates and ACME account. */
    public function purgeAll(): void;
}
