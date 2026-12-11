<?php

namespace App\Services\Dns;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * DNS over HTTPS (JSON API) resolver. Works with Cloudflare (cloudflare-dns.com/dns-query)
 * and Google (dns.google/resolve), which share the same response shape.
 */
final class DohResolver implements DnsResolver
{
    private const TYPES = [1 => 'A', 5 => 'CNAME', 28 => 'AAAA', 257 => 'CAA'];

    public function __construct(
        private readonly string $name,
        private readonly string $endpoint,
        private readonly int $timeout = 5,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function query(string $host, string $type): DnsAnswer
    {
        try {
            // Exactly one Accept value: Cloudflare answers 400 to "application/json, application/dns-json".
            $response = Http::timeout($this->timeout)
                ->accept('application/dns-json')
                ->get($this->endpoint, ['name' => $host, 'type' => $type]);
        } catch (Throwable $e) {
            return new DnsAnswer($this->name, $host, $type, DnsAnswer::ERROR, error: 'Resolver unreachable: '.class_basename($e));
        }

        if (! $response->successful()) {
            return new DnsAnswer($this->name, $host, $type, DnsAnswer::ERROR, error: 'Resolver HTTP '.$response->status());
        }

        $json = $response->json() ?? [];
        $rcode = $json['Status'] ?? 2;

        if ($rcode === 3) {
            return new DnsAnswer($this->name, $host, $type, DnsAnswer::NXDOMAIN);
        }
        if ($rcode !== 0) {
            return new DnsAnswer($this->name, $host, $type, DnsAnswer::ERROR, error: 'DNS rcode '.$rcode);
        }

        $records = [];
        foreach ($json['Answer'] ?? [] as $row) {
            $rrtype = self::TYPES[$row['type'] ?? 0] ?? null;
            if (! $rrtype) {
                continue;
            }
            $data = (string) ($row['data'] ?? '');
            $data = $rrtype === 'CAA' ? self::normalizeCaa($data) : strtolower(rtrim($data, '.'));
            $records[] = ['type' => $rrtype, 'data' => $data, 'ttl' => $row['TTL'] ?? null];
        }

        return new DnsAnswer($this->name, $host, $type, DnsAnswer::OK, $records);
    }

    /**
     * Normalise CAA to `flags tag "value"`. Cloudflare returns RFC 3597 generic hex
     * (`\# 22 00 05 69 73 73 75 65 ...`), Google returns presentation format.
     */
    public static function normalizeCaa(string $data): string
    {
        if (str_starts_with($data, '\\#')) {
            $hex = preg_split('/\s+/', trim(substr($data, 2)));
            array_shift($hex); // length
            $bytes = array_map('hexdec', $hex);
            $flags = $bytes[0] ?? 0;
            $tagLen = $bytes[1] ?? 0;
            $tag = implode('', array_map('chr', array_slice($bytes, 2, $tagLen)));
            $value = implode('', array_map('chr', array_slice($bytes, 2 + $tagLen)));

            return sprintf('%d %s "%s"', $flags, strtolower($tag), $value);
        }

        return $data;
    }
}
