<?php

namespace App\Services\Dns;

use App\Models\LocalDnsRecord;

/**
 * Answers from the local_dns_records table instead of public DNS, so custom domains
 * can be tested on a dev machine. Behaves like a recursive resolver for what the
 * verifier needs: an A query follows one CNAME and returns the chain.
 */
final class LocalResolver implements DnsResolver
{
    public function name(): string
    {
        return 'local';
    }

    public function query(string $host, string $type): DnsAnswer
    {
        $records = $this->records($host, $type);

        if ($type === 'A' && ! $records) {
            foreach ($this->records($host, 'CNAME') as $cname) {
                $records[] = $cname;
                array_push($records, ...$this->records($cname['data'], 'A'));
            }
        }

        $known = LocalDnsRecord::where('host', $host)->exists();

        return new DnsAnswer('local', $host, $type, $records || $known ? DnsAnswer::OK : DnsAnswer::NXDOMAIN, $records);
    }

    /** @return array<int, array{type: string, data: string, ttl: int|null}> */
    private function records(string $host, string $type): array
    {
        return LocalDnsRecord::where('host', $host)->where('type', $type)->orderBy('id')->get()
            ->map(fn (LocalDnsRecord $r) => ['type' => $r->type, 'data' => $r->value, 'ttl' => 60])
            ->all();
    }
}
