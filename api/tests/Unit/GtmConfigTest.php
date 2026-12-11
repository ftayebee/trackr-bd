<?php

namespace Tests\Unit;

use App\Support\GtmConfig;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class GtmConfigTest extends TestCase
{
    public function test_parses_a_server_container_config_string(): void
    {
        $config = GtmConfig::parse(base64_encode('id=GTM-TEST1234&env=1&auth=abc123XYZ'));

        $this->assertSame('GTM-TEST1234', $config->containerId);
        $this->assertSame('1', $config->environment);
        $this->assertSame('abc123XYZ', $config->auth);
    }

    public function test_rejects_non_base64(): void
    {
        $this->expectException(InvalidArgumentException::class);
        GtmConfig::parse('not base64 at all!!');
    }

    public function test_rejects_web_container_ids_and_missing_auth(): void
    {
        $this->assertFalse(GtmConfig::isValid(base64_encode('id=G-ABC123&env=1&auth=x')));
        $this->assertFalse(GtmConfig::isValid(base64_encode('id=GTM-ABCD123&env=1')));
    }
}
