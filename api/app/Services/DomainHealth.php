<?php

namespace App\Services;

use App\Enums\DomainStatus;
use App\Models\Domain;
use Carbon\CarbonInterface;

/**
 * Looks again at a custom domain that is already active: a customer can remove its DNS record at any time, and
 * tracking on that host then stops without anything on our side changing. The domain's status is left alone
 * (the route and certificate stay ready for when the record comes back); only failing_since says it is down.
 */
class DomainHealth
{
    public function __construct(private readonly DomainVerifier $verifier) {}

    public function check(Domain $domain, ?CarbonInterface $now = null): void
    {
        if ($domain->isBuiltin() || $domain->status !== DomainStatus::Active) {
            return;
        }
        $now ??= now();
        $answered = array_filter($this->verifier->observe($domain), fn (string $verdict) => $verdict !== 'error');

        $changes = ['health_checked_at' => $now];
        if (in_array('match', $answered, true)) {
            $changes += ['health_failed_at' => null, 'failing_since' => null];
        } elseif ($answered && ! in_array('proxied', $answered, true)) {
            // Failed. One bad check can be a resolver hiccup, so the domain is marked only on the second in a row.
            $changes += $domain->health_failed_at
                ? ['failing_since' => $domain->failing_since ?? $domain->health_failed_at]
                : ['health_failed_at' => $now];
        }
        // No resolver answered, or the record is behind Cloudflare's proxy: we cannot tell, so nothing changes.

        $domain->forceFill($changes)->saveQuietly();
    }
}
