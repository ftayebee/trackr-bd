<?php

namespace App\Services\Usage;

/** Tests and gateway-less setups: entries set directly, newest first. */
class InMemoryRequestLogSource implements RequestLogSource
{
    /** @var array<string, list<array<string, mixed>>> */
    public array $entries = [];

    public function latest(string $publicId, int $limit = 1000): array
    {
        return array_slice($this->entries[$publicId] ?? [], 0, $limit);
    }
}
