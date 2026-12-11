<?php

namespace Tests\Unit;

use App\Services\Dns\DohResolver;
use App\Support\HostName;
use PHPUnit\Framework\TestCase;

class HostNameTest extends TestCase
{
    public function test_normalizes_pasted_urls(): void
    {
        $this->assertSame('track.example.com', HostName::normalize(' HTTPS://Track.Example.com:443/path?x=1 '));
        $this->assertSame('track.example.com', HostName::normalize('track.example.com.'));
    }

    public function test_validates_hostnames(): void
    {
        $this->assertTrue(HostName::isValid('sst.ironflue.com'));
        $this->assertFalse(HostName::isValid('-bad.example.com'));
        $this->assertFalse(HostName::isValid('under_score.example.com'));
        $this->assertFalse(HostName::isValid('10.0.0.1'));
    }

    public function test_lineage_for_caa_tree_climbing(): void
    {
        $this->assertSame(['a.b.example.com', 'b.example.com', 'example.com'], HostName::lineage('a.b.example.com'));
    }

    public function test_cidr_matching(): void
    {
        $this->assertTrue(HostName::ipInCidrs('104.21.3.4', ['104.16.0.0/13']));
        $this->assertFalse(HostName::ipInCidrs('104.198.8.50', ['104.16.0.0/13']));
    }

    public function test_decodes_cloudflare_generic_caa(): void
    {
        // 0 issue "letsencrypt.org"
        $hex = '\# 22 00 05 69 73 73 75 65 6c 65 74 73 65 6e 63 72 79 70 74 2e 6f 72 67';
        $this->assertSame('0 issue "letsencrypt.org"', DohResolver::normalizeCaa($hex));
        $this->assertSame('0 issue "digicert.com"', DohResolver::normalizeCaa('0 issue "digicert.com"'));
    }
}
