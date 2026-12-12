<?php

namespace App\Jobs;

use App\Enums\DomainStatus;
use App\Models\Domain;
use App\Services\DomainVerifier;
use App\Services\Gateway\GatewayCerts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Makes an HTTPS request to the gateway for the domain's host, which triggers on-demand
 * issuance, then reads the result from gw:certs. Retries for about two minutes.
 *
 * In re-warm mode (after `certificates:reset`) the domain stays active whatever happens;
 * only its certificate details are updated.
 */
class WarmUpCertificateJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    /** @var int[] seconds between attempts: about 2 minutes in total */
    public array $backoff = [5, 10, 15, 20, 20, 20, 20];

    public function __construct(public string $domainId, public bool $rewarm = false)
    {
        $this->onQueue('dns');
    }

    public function handle(GatewayCerts $certs, DomainVerifier $verifier): void
    {
        $domain = Domain::with('container.workspace')->find($this->domainId);
        $expected = $this->rewarm ? DomainStatus::Active : DomainStatus::Issuing;
        if (! $domain || $domain->isBuiltin() || $domain->status !== $expected) {
            return;
        }

        $this->knock($domain->host);
        $result = $certs->get($domain->host);

        if (! empty($result['current']) && ($result['last_attempt']['ok'] ?? false)) {
            $domain->forceFill([
                'status' => DomainStatus::Active,
                'status_reason' => null,
                'cert_expires_at' => $result['current']['not_after'],
                'observed' => self::withCertificate($domain->observed, $result['current']),
                'next_check_at' => null,
            ])->save();
            if (! $this->rewarm) {
                $verifier->notifyStatusChange($domain);
            }

            return;
        }

        if ($result && ($result['last_attempt']['ok'] ?? true) === false) {
            $error = self::scrub((string) ($result['last_attempt']['error'] ?? 'unknown error'));
            if ($this->rewarm) {
                Log::warning('Certificate re-warm failed; the domain stays active and the daily check will report it.', ['host' => $domain->host, 'error' => $error]);
            } else {
                $this->fail($domain, $verifier, 'The certificate authority did not issue the certificate: '.$error);
            }

            return;
        }

        throw new RuntimeException("No certificate for {$domain->host} yet."); // retried with backoff
    }

    public function failed(?Throwable $e): void
    {
        $domain = Domain::with('container.workspace')->find($this->domainId);
        if ($this->rewarm) {
            Log::warning('Certificate re-warm did not finish; the daily check will pick it up.', ['domain' => $this->domainId, 'error' => $e?->getMessage()]);

            return;
        }
        if ($domain && $domain->status === DomainStatus::Issuing) {
            $this->fail($domain, app(DomainVerifier::class), 'The certificate was not issued in time.');
        }
    }

    /** @param  array<string, mixed>|null  $observed */
    public static function withCertificate(?array $observed, array $current, ?string $renewalError = null): array
    {
        $observed ??= [];
        $observed['certificate'] = array_filter([
            'issuer' => $current['issuer'] ?? null,
            'not_after' => $current['not_after'] ?? null,
            'renewal_error' => $renewalError,
        ]);

        return $observed;
    }

    public static function scrub(string $error): string
    {
        $error = preg_replace('/-----BEGIN [A-Z ]+-----.*?-----END [A-Z ]+-----/s', '[pem redacted]', $error);

        return str($error)->limit(300)->toString();
    }

    private function fail(Domain $domain, DomainVerifier $verifier, string $reason): void
    {
        $domain->forceFill(['status' => DomainStatus::AcmeFailed, 'status_reason' => $reason, 'next_check_at' => null])->save();
        $verifier->notifyStatusChange($domain);
    }

    /** HTTPS request to the gateway with the domain's SNI; the handshake triggers issuance. */
    private function knock(string $host): void
    {
        $port = (int) config('platform.tls.gateway_port');
        $caFile = config('platform.tls.ca_file');
        try {
            Http::withOptions([
                'verify' => is_file($caFile) ? $caFile : true,
                'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:".config('platform.tls.gateway_address')]],
            ])->timeout(20)->get("https://{$host}:{$port}/healthy");
        } catch (ConnectionException) {
            // The gateway records the outcome in gw:certs either way.
        }
    }
}
