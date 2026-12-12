<?php

namespace App\Services\Usage;

/** Where the gateway leaves its counters: one hash per UTC hour, public_id => requests. */
interface UsageSource
{
    /** @return array<string, string|int> */
    public function hour(string $key): array;
}
