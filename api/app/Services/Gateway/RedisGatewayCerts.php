<?php

namespace App\Services\Gateway;

use Illuminate\Support\Facades\Redis;

class RedisGatewayCerts implements GatewayCerts
{
    public const KEY = 'gw:certs';

    public function __construct(private readonly string $connection) {}

    public function get(string $host): ?array
    {
        $raw = Redis::connection($this->connection)->hget(self::KEY, $host);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : null;
    }

    public function forget(string $host): void
    {
        Redis::connection($this->connection)->hdel(self::KEY, [$host]);
    }

    public function purgeAll(): void
    {
        $redis = Redis::connection($this->connection);
        // gw:tls:* (certificates, keys, account), gw:tls-meta and gw:tls-lock:* (see the gateway's tlsstore).
        $keys = array_merge([self::KEY], $redis->keys('gw:tls:*'), $redis->keys('gw:tls-*'));
        $redis->del($keys);
    }
}
