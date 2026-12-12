<?php

namespace App\Services\Gateway;

/** Test double for gw:certs. */
class InMemoryGatewayCerts implements GatewayCerts
{
    /** @var array<string, array> */
    public array $entries = [];

    public bool $purged = false;

    public function get(string $host): ?array
    {
        return $this->entries[$host] ?? null;
    }

    public function forget(string $host): void
    {
        unset($this->entries[$host]);
    }

    public function purgeAll(): void
    {
        $this->entries = [];
        $this->purged = true;
    }
}
