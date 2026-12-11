<?php

namespace App\Services\Dns;

interface DnsResolver
{
    public function name(): string;

    /** @param  string  $type  A | AAAA | CNAME | CAA */
    public function query(string $host, string $type): DnsAnswer;
}
