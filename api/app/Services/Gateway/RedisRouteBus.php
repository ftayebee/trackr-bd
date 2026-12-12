<?php

namespace App\Services\Gateway;

use Illuminate\Support\Facades\Redis;

final class RedisRouteBus implements RouteBus
{
    public const KEY_ROUTES = 'gw:routes';

    public const KEY_SCHEMA = 'gw:schema';

    public const KEY_VERSION = 'gw:v';

    public const CHANNEL = 'cfg:updates';

    public function __construct(private readonly string $connection) {}

    public function put(string $host, array $route): void
    {
        $redis = Redis::connection($this->connection);
        $route['v'] = (int) $redis->incr(self::KEY_VERSION);
        $redis->hset(self::KEY_ROUTES, $host, json_encode($route, JSON_UNESCAPED_SLASHES));
        $redis->publish(self::CHANNEL, $host);
    }

    public function forget(string $host): void
    {
        $redis = Redis::connection($this->connection);
        $redis->hdel(self::KEY_ROUTES, $host);
        $redis->publish(self::CHANNEL, $host);
    }

    public function publishControl(string $message): void
    {
        Redis::connection($this->connection)->publish(self::CHANNEL, $message);
    }

    public function isInitialized(): bool
    {
        return (bool) Redis::connection($this->connection)->exists(self::KEY_SCHEMA);
    }

    public function replaceAll(array $routesByHost): void
    {
        $redis = Redis::connection($this->connection);
        $version = (int) $redis->incr(self::KEY_VERSION);

        $redis->transaction(function ($tx) use ($routesByHost, $version) {
            $tx->set(self::KEY_SCHEMA, self::SCHEMA);
            $tx->del(self::KEY_ROUTES);
            foreach ($routesByHost as $host => $route) {
                $tx->hset(self::KEY_ROUTES, $host, json_encode($route + ['v' => $version], JSON_UNESCAPED_SLASHES));
            }
        });
        $redis->publish(self::CHANNEL, '*');
    }
}
