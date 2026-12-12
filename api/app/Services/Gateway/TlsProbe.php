<?php

namespace App\Services\Gateway;

/**
 * Opens a TLS connection to the gateway with a customer host as SNI. The handshake makes
 * the gateway obtain the certificate on demand; the certificate it presents (verified
 * against the configured CA) is evidence of what is being served.
 */
class TlsProbe
{
    public function __construct(
        private readonly string $address,
        private readonly int $port,
        private readonly ?string $caFile,
        private readonly int $timeout = 20,
    ) {}

    /** @return array{issuer: string, not_after: string, serial: ?string}|null the verified certificate, or null if the handshake failed */
    public function handshake(string $host): ?array
    {
        $ssl = [
            'peer_name' => $host,
            'SNI_enabled' => true,
            'verify_peer' => true,
            'verify_peer_name' => true,
            'capture_peer_cert' => true,
        ];
        if ($this->caFile && is_file($this->caFile)) {
            $ssl['cafile'] = $this->caFile;
        }
        $stream = @stream_socket_client("ssl://{$this->address}:{$this->port}", $errno, $error, $this->timeout, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => $ssl]));
        if (! $stream) {
            return null;
        }
        $cert = stream_context_get_params($stream)['options']['ssl']['peer_certificate'] ?? null;
        fclose($stream);
        $info = $cert ? openssl_x509_parse($cert) : false;
        if (! $info || empty($info['validTo_time_t'])) {
            return null;
        }

        return [
            'issuer' => (string) ($info['issuer']['CN'] ?? $info['issuer']['O'] ?? 'unknown'),
            'not_after' => gmdate('Y-m-d\TH:i:s\Z', $info['validTo_time_t']),
            'serial' => $info['serialNumberHex'] ?? null,
        ];
    }
}
