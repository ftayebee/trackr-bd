<?php

namespace App\Services\Dns;

final class DnsAnswer
{
    public const OK = 'ok';

    public const NXDOMAIN = 'nxdomain';

    public const ERROR = 'error';

    /**
     * @param  array<int, array{type: string, data: string, ttl: int|null}>  $records  all answer records, including CNAME chain
     */
    public function __construct(
        public readonly string $resolver,
        public readonly string $name,
        public readonly string $type,
        public readonly string $status,
        public readonly array $records = [],
        public readonly ?string $error = null,
    ) {}

    /** @return string[] */
    public function values(string $type): array
    {
        return array_values(array_map(
            fn ($r) => $r['data'],
            array_filter($this->records, fn ($r) => $r['type'] === $type),
        ));
    }

    public function failed(): bool
    {
        return $this->status === self::ERROR;
    }

    public function toArray(): array
    {
        return array_filter([
            'status' => $this->status,
            'records' => $this->records,
            'error' => $this->error,
        ], fn ($v) => $v !== null && $v !== []);
    }
}
