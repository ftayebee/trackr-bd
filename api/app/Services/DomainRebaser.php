<?php

namespace App\Services;

use App\Models\Domain;
use App\Models\Region;
use Illuminate\Support\Facades\DB;

/**
 * Rewrites the platform-owned hostnames (region ingress hosts and every container's
 * built-in host) to the current TRACKING_BASE_DOMAIN. Customer domains are untouched.
 */
class DomainRebaser
{
    /** Returns the number of built-in hosts rewritten. */
    public function rebase(): int
    {
        $base = config('platform.tracking_base_domain');

        return DB::transaction(function () use ($base) {
            foreach (Region::all() as $region) {
                $region->forceFill(['ingress_host' => "{$region->code}.{$base}"])->save();
            }

            $changed = 0;
            Domain::query()->where('kind', 'builtin')->with('container.region')->each(function (Domain $domain) use (&$changed) {
                if (! $domain->container) {
                    return;
                }
                $host = $domain->container->builtinHost();
                if ($domain->host !== $host || $domain->expected_target !== $domain->container->ingressRegion()->ingress_host) {
                    $domain->forceFill(['host' => $host, 'expected_target' => $domain->container->ingressRegion()->ingress_host])->saveQuietly();
                    $changed++;
                }
            });

            return $changed;
        });
    }
}
