<?php

namespace App\Services\Usage;

use Illuminate\Support\Facades\Redis;

class RedisRequestLogSource implements RequestLogSource
{
    public function __construct(private readonly string $connection) {}

    public function latest(string $publicId, int $limit = 1000): array
    {
        $rows = Redis::connection($this->connection)->lrange('gw:log:'.$publicId, 0, max(0, $limit - 1)) ?: [];

        return array_values(array_filter(array_map(fn ($row) => json_decode($row, true), $rows), 'is_array'));
    }
}
