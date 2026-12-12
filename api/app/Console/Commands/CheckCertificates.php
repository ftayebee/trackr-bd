<?php

namespace App\Console\Commands;

use App\Enums\DomainStatus;
use App\Jobs\WarmUpCertificateJob;
use App\Models\Domain;
use App\Services\DomainVerifier;
use App\Services\Gateway\GatewayCerts;
use App\Support\PlatformEvents;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Daily: copy each active domain's certificate details from gw:certs, so renewals show
 * in the dashboard. A failed renewal keeps the domain active (certmagic keeps trying);
 * only an expired certificate stops the domain.
 */
#[Signature('certificates:check')]
#[Description('Refresh certificate expiry and renewal status for active custom domains')]
class CheckCertificates extends Command
{
    public function handle(GatewayCerts $certs, DomainVerifier $verifier): int
    {
        $updated = 0;
        Domain::query()->with('container.workspace')->where('kind', 'custom')->where('status', DomainStatus::Active)
            ->each(function (Domain $domain) use ($certs, $verifier, &$updated) {
                $result = $certs->get($domain->host);
                if (empty($result['current']['not_after'])) {
                    return;
                }
                $current = $result['current'];
                $notAfter = Carbon::parse($current['not_after']);
                $renewalFailed = ($result['last_attempt']['ok'] ?? true) === false;

                if ($notAfter->isPast()) {
                    $domain->forceFill([
                        'status' => DomainStatus::AcmeFailed,
                        'status_reason' => 'The certificate expired on '.$notAfter->toDayDateTimeString().' UTC and could not be renewed: '
                            .WarmUpCertificateJob::scrub((string) ($result['last_attempt']['error'] ?? 'unknown error')),
                    ])->save();
                    $verifier->notifyStatusChange($domain); // tracking on this host has stopped
                    PlatformEvents::fire('certificate.expired', [
                        'host' => $domain->host, 'workspace_id' => $domain->container?->workspace_id, 'reason' => $domain->status_reason,
                    ]);
                    $this->warn("{$domain->host}: certificate expired");
                    $updated++;

                    return;
                }

                $domain->forceFill([
                    'cert_expires_at' => $notAfter,
                    'observed' => WarmUpCertificateJob::withCertificate(
                        $domain->observed, $current,
                        $renewalFailed ? WarmUpCertificateJob::scrub((string) ($result['last_attempt']['error'] ?? 'unknown error')) : null,
                    ),
                ])->save();
                $updated++;

                if ($renewalFailed) {
                    Log::warning('Certificate renewal failed; still serving the current certificate.', ['host' => $domain->host]);
                }
                if ($notAfter->lt(now()->addDays(7))) {
                    Log::warning('Certificate expires within 7 days.', ['host' => $domain->host, 'not_after' => $current['not_after']]);
                }
            });

        $this->line("{$updated} domain(s) updated.");

        return self::SUCCESS;
    }
}
