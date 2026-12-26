<?php

namespace App\Services\Usage;

/**
 * Where the gateway leaves its counters, one hash per UTC hour (YmdH):
 * "gw:usage:<hour>" holds public_id => requests, and "gw:events:<hour>" holds "public_id|event name" => count.
 */
interface UsageSource
{
    /** @return array<string, string|int> */
    public function hour(string $key): array;
}
