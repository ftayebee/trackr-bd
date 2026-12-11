<?php

namespace Tests\Feature;

use App\Services\Dns\DnsAnswer;
use App\Services\Dns\DohResolver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DohResolverTest extends TestCase
{
    public function test_sends_a_single_dns_json_accept_header_and_parses_answers(): void
    {
        Http::fake(['cloudflare-dns.com/*' => Http::response(['Status' => 0, 'Answer' => [
            ['name' => 'data.shop.com.', 'type' => 5, 'TTL' => 300, 'data' => 'EU.trk.example.io.'],
        ]])]);

        $answer = (new DohResolver('cloudflare', 'https://cloudflare-dns.com/dns-query'))->query('data.shop.com', 'CNAME');

        $this->assertSame(DnsAnswer::OK, $answer->status);
        $this->assertSame(['eu.trk.example.io'], $answer->values('CNAME'));
        Http::assertSent(fn (Request $r) => $r->header('Accept') === ['application/dns-json']
            && str_contains($r->url(), 'name=data.shop.com') && str_contains($r->url(), 'type=CNAME'));
    }

    public function test_nxdomain_and_http_errors(): void
    {
        Http::fake(['dns.google/*' => Http::sequence()->push(['Status' => 3])->push('', 400)]);
        $resolver = new DohResolver('google', 'https://dns.google/resolve');

        $this->assertSame(DnsAnswer::NXDOMAIN, $resolver->query('nope.shop.com', 'A')->status);
        $failed = $resolver->query('nope.shop.com', 'A');
        $this->assertTrue($failed->failed());
        $this->assertSame('Resolver HTTP 400', $failed->error);
    }
}
