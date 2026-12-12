<?php

namespace App\Services\Dns;

use App\Models\Domain;
use App\Models\LocalDnsRecord;
use InvalidArgumentException;

/**
 * Plays the customer's DNS provider for the `local` driver: one click creates the
 * records a real customer would (or the mistakes they make).
 */
final class DnsSimulator
{
    public const ACTIONS = ['correct_cname', 'wrong_cname', 'cloudflare_proxy', 'blocking_caa', 'clear'];

    public const WRONG_TARGET = 'wrong.example.net';

    public const CLOUDFLARE_IP = '104.16.0.1';

    public const BLOCKING_CAA = '0 issue "digicert.com"';

    public static function enabled(): bool
    {
        return array_values((array) config('platform.dns.resolvers')) === ['local'];
    }

    public function apply(Domain $domain, string $action): void
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException("Unknown DNS action: {$action}");
        }
        $host = $domain->host;
        $parent = implode('.', array_slice(explode('.', $host), 1));

        LocalDnsRecord::where('host', $host)->delete();
        LocalDnsRecord::where('host', $parent)->where('type', 'CAA')->delete();

        match ($action) {
            'correct_cname' => $this->add($host, 'CNAME', $domain->expected_target),
            'wrong_cname' => $this->add($host, 'CNAME', self::WRONG_TARGET),
            'cloudflare_proxy' => $this->add($host, 'A', self::CLOUDFLARE_IP),
            // CAA is only checked once the CNAME is right, so this sets both.
            'blocking_caa' => [$this->add($host, 'CNAME', $domain->expected_target), $this->add($parent, 'CAA', self::BLOCKING_CAA)],
            'clear' => null,
        };
    }

    private function add(string $host, string $type, string $value): void
    {
        LocalDnsRecord::create(['host' => $host, 'type' => $type, 'value' => $value]);
    }
}
