<?php

namespace App\Services\Runtime;

use App\Enums\DomainStatus;
use App\Models\Domain;

/**
 * Stand-in until the Go gateway (certmagic on-demand TLS) exists (roadmap phase 3).
 * The real issuer publishes the host to the gateway and warms it up with an HTTPS request.
 */
final class SimulatedCertificateIssuer implements CertificateIssuer
{
    public function issue(Domain $domain): void
    {
        $observed = $domain->observed ?? [];
        $observed['certificate'] = ['issuer' => 'simulated', 'note' => 'No gateway in this environment; no certificate was requested.'];

        $domain->forceFill([
            'status' => DomainStatus::Active,
            'status_reason' => null,
            'observed' => $observed,
            'verified_at' => $domain->verified_at ?? now(),
            'cert_expires_at' => now()->addDays(90),
            'next_check_at' => null,
        ])->save();
    }

    public function isSimulated(): bool
    {
        return true;
    }
}
