<?php

namespace App\Services\Usage;

/**
 * Where the gateway leaves its request log: one capped list per container, newest first,
 * entries keyed t (unix ms), m, p, h, s, d, b, e (see gateway/internal/reqlog).
 */
interface RequestLogSource
{
    /** @return list<array<string, mixed>> decoded entries, newest first */
    public function latest(string $publicId, int $limit = 1000): array;
}
