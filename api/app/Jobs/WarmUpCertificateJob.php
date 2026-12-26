<?php

namespace App\Jobs;

use App\Enums\DomainStatus;
use App\Models\Domain;
use App\Services\DomainVerifier;
use App\Services\Gateway\GatewayCerts;
use App\Services\Gateway\TlsProbe;
use App\Support\PlatformEvents;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Makes a TLS handshake with the gateway for the domain's host, which triggers on-demand
 * issuance, then reads the result from gw:certs (or the verified certificate presented). Retries for about two minutes.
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

    public function handle(GatewayCerts $certs, DomainVerifier $verifier, TlsProbe $probe): void
    {
        $domain = Domain::with('container.workspace')->find($this->domainId);
        $expected = $this->rewarm ? DomainStatus::Active : DomainStatus::Issuing;
        if (! $domain || $domain->isBuiltin() || $domain->status !== $expected) {
            return;
        }

        $presented = $probe->handshake($domain->host);
        $result = $certs->get($domain->host);

        // After a region move a stored certificate may date from the old address, and an active domain lets the
        // customer resume: only a handshake now shows that HTTPS works. A failed first order is still reported below.
        if ($domain->container_move_id !== null && ! $presented && self::servedCertificate($result)) {
            throw new RuntimeException("{$domain->host} does not answer HTTPS yet."); // retried with backoff
        }

        // gw:certs has the details when the gateway recorded an issuance; the verified
        // handshake covers a certificate served from storage with no new event.
        if ($current = self::servedCertificate($result) ?? self::servedCertificate(['current' => $presented])) {
            $renewalFailed = ($result['last_attempt']['ok'] ?? true) === false;
            $domain->forceFill([
                'status' => DomainStatus::Active,
                'status_reason' => null,
                'cert_expires_at' => $current['not_after'],
                'observed' => self::withCertificate($domain->observed, $current,
                    $renewalFailed ? self::scrub((string) ($result['last_attempt']['error'] ?? 'unknown error')) : null),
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

    /**
     * The certificate the gateway is serving for a host, if it has one that has not expired.
     * A failed renewal does not stop it being served.
     *
     * @return array{issuer: string, not_after: string, serial?: string}|null
     */
    public static function servedCertificate(?array $result): ?array
    {
        $current = $result['current'] ?? null;
        if (empty($current['not_after'])) {
            return null;
        }

        return Carbon::parse($current['not_after'])->isFuture() ? $current : null;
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
        PlatformEvents::fire('domain.acme_failed', [
            'host' => $domain->host, 'workspace_id' => $domain->container?->workspace_id, 'reason' => $reason,
        ]);
    }
}
