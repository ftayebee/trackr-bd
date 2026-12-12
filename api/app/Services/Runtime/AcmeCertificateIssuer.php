<?php

namespace App\Services\Runtime;

use App\Jobs\WarmUpCertificateJob;
use App\Models\Domain;
use App\Services\Gateway\GatewayCerts;

/**
 * Real certificates from the gateway's on-demand ACME (certmagic). The domain is
 * already `issuing` and published with tls=allow when this runs; the warm-up job
 * triggers issuance with an HTTPS request and reads the result from gw:certs.
 */
final class AcmeCertificateIssuer implements CertificateIssuer
{
    public function __construct(private readonly GatewayCerts $certs) {}

    public function issue(Domain $domain): void
    {
        $this->certs->forget($domain->host); // an old failure must not be read as this attempt's result
        WarmUpCertificateJob::dispatch($domain->id);
    }

    public function isSimulated(): bool
    {
        return false;
    }
}
