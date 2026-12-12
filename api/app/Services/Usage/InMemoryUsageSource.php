<?php

namespace App\Services\Usage;

/** Tests and gateway-less setups: counters set directly. */
class InMemoryUsageSource implements UsageSource
{
    /** @var array<string, array<string, string|int>> */
    public array $hours = [];

    public function hour(string $key): array
    {
        return $this->hours[$key] ?? [];
    }
}
