<?php

namespace App\Services\Dns;

final class ResolverPool
{
    /** @param  DnsResolver[]  $resolvers */
    public function __construct(private readonly array $resolvers) {}

    public static function fromConfig(): self
    {
        $endpoints = config('platform.dns.endpoints');
        $timeout = (int) config('platform.dns.timeout', 5);

        $resolvers = [];
        foreach (config('platform.dns.resolvers') as $name) {
            if ($name === 'local') {
                $resolvers[] = new LocalResolver;
            } elseif (isset($endpoints[$name])) {
                $resolvers[] = new DohResolver($name, $endpoints[$name], $timeout);
            }
        }

        return new self($resolvers);
    }

    /** @return DnsResolver[] */
    public function all(): array
    {
        return $this->resolvers;
    }
}
