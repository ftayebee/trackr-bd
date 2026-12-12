<?php

namespace App\Services\Usage;

use Illuminate\Support\Facades\Redis;

class RedisUsageSource implements UsageSource
{
    public function __construct(private readonly string $connection) {}

    public function hour(string $key): array
    {
        return Redis::connection($this->connection)->hgetall($key) ?: [];
    }
}
