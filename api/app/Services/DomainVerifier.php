<?php

namespace App\Services;

use App\Enums\DomainStatus;
use App\Models\Container;
use App\Models\Domain;
use App\Notifications\DomainStatusChanged;
use App\Services\Dns\DnsAnswer;
use App\Services\Dns\DnsResolver;
use App\Services\Dns\ResolverPool;
use App\Services\Runtime\CertificateIssuer;
use App\Support\HostName;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Checks a custom domain's DNS against every configured resolver and moves it
 * through the state machine (Doc 5 §5):
 *   pending_dns -> dns_ok -> issuing -> active
 *   failures: dns_mismatch, proxied_detected, caa_blocked, expired_unverified
 * Every check stores what each resolver actually saw, so the UI can say what is wrong.
 */
class DomainVerifier
{
    public function __construct(
        private readonly ResolverPool $resolvers,
        private readonly CertificateIssuer $issuer,
    ) {}

    public function verify(Domain $domain): Domain
    {
        if ($domain->isBuiltin() || ! $domain->status->isChecking()) {
            return $domain;
        }

        $domain->loadMissing('container.region');
        $container = $domain->container;
        $region = $container->ingressRegion();
        $before = $domain->status;

        $perResolver = [];
        $checks = [];
        foreach ($this->resolvers->all() as $resolver) {
            [$verdict, $observed, $answers] = $this->checkWith($resolver, $domain, $region->ingress_host, $region->ipv4);
            $perResolver[$resolver->name()] = ['verdict' => $verdict] + $observed;
            foreach ($answers as $answer) {
                $checks[] = [
                    'domain_id' => $domain->id,
                    'resolver' => $resolver->name(),
                    'rrtype' => $answer->type,
                    'answer' => json_encode($answer->toArray()),
                    'ok' => $verdict === 'match',
                    'error' => $answer->error,
                    'checked_at' => now(),
                ];
            }
        }

        [$status, $reason] = $this->decide($perResolver, $domain, $region->ingress_host, $region->ipv4);

        $caa = null;
        if ($status === DomainStatus::DnsOk) {
            $caa = $this->checkCaa($domain->host);
            if ($caa['blocked']) {
                $status = DomainStatus::CaaBlocked;
                $reason = sprintf(
                    'A CAA record on %s only allows %s to issue certificates. Add: %s CAA 0 issue "letsencrypt.org"',
                    $caa['name'], implode(', ', $caa['issuers']), $caa['name'],
                );
            }
        }

        $current = DB::transaction(function () use ($domain, $container, $checks, $status, $reason, $perResolver, $caa): bool {
            // A region move changed the record this check looked for; its own checks have been restarted.
            $now = Container::withTrashed()->whereKey($domain->container_id)->lockForUpdate()->first(['id', 'region_id', 'address_region_id']);
            if ($now?->region_id !== $container->region_id || $now->address_region_id !== $container->address_region_id) {
                return false;
            }
            if ($checks) {
                $domain->checks()->insert($checks);
            }

            $attempts = $domain->check_attempts + 1;
            $domain->forceFill([
                'status' => $status,
                'status_reason' => $reason,
                'observed' => array_filter(['resolvers' => $perResolver, 'caa' => $caa]),
                'check_attempts' => $attempts,
                'last_checked_at' => now(),
                'next_check_at' => $this->nextCheckAt($domain, $status, $attempts),
                'verified_at' => $status === DomainStatus::DnsOk ? now() : $domain->verified_at,
            ])->save();

            return true;
        });
        if (! $current) {
            return $domain->refresh();
        }

        if ($domain->status === DomainStatus::DnsOk) {
            $domain->forceFill(['status' => DomainStatus::Issuing])->save();
            $this->issuer->issue($domain);
            $domain->refresh();
        }

        if ($domain->status !== $before && in_array($domain->status, [DomainStatus::Active, DomainStatus::ExpiredUnverified], true)) {
            $this->notify($domain);
        }

        return $domain;
    }

    /**
     * What every resolver sees for the domain right now, storing nothing and changing no status.
     *
     * @return array<string, string> resolver name => verdict (match|mismatch|proxied|missing|error)
     */
    public function observe(Domain $domain): array
    {
        $domain->loadMissing('container.region');
        $region = $domain->container->ingressRegion();

        $verdicts = [];
        foreach ($this->resolvers->all() as $resolver) {
            [$verdicts[$resolver->name()]] = $this->checkWith($resolver, $domain, $region->ingress_host, $region->ipv4);
        }

        return $verdicts;
    }

    /**
     * @return array{0: string, 1: array, 2: DnsAnswer[]} verdict (match|mismatch|proxied|missing|error), observed values, raw answers
     */
    private function checkWith(DnsResolver $resolver, Domain $domain, string $target, ?string $ipv4): array
    {
        $answers = [];

        if ($domain->record_type === 'cname') {
            $cname = $resolver->query($domain->host, 'CNAME');
            $answers[] = $cname;
            if ($cname->failed()) {
                return ['error', ['error' => $cname->error], $answers];
            }
            $targets = $cname->values('CNAME');
            if ($targets) {
                return [in_array($target, $targets, true) ? 'match' : 'mismatch', ['cname' => $targets], $answers];
            }
        }

        $a = $resolver->query($domain->host, 'A');
        $answers[] = $a;
        if ($a->failed()) {
            return ['error', ['error' => $a->error], $answers];
        }

        $chain = $a->values('CNAME');
        $ips = $a->values('A');
        $observed = array_filter(['cname' => $chain, 'a' => $ips]);

        if ($chain && in_array($target, $chain, true)) {
            return ['match', $observed, $answers];
        }
        if (! $ips) {
            return ['missing', $observed, $answers];
        }
        if (collect($ips)->every(fn ($ip) => HostName::ipInCidrs($ip, config('platform.cloudflare_ipv4_ranges')))) {
            return ['proxied', $observed, $answers];
        }
        if ($ipv4 && collect($ips)->every(fn ($ip) => $ip === $ipv4)) {
            return ['match', $observed, $answers];
        }

        return ['mismatch', $observed, $answers];
    }

    /** @return array{0: DomainStatus, 1: ?string} */
    private function decide(array $perResolver, Domain $domain, string $target, ?string $ipv4): array
    {
        $verdicts = collect($perResolver)->pluck('verdict');
        $answered = $verdicts->reject(fn ($v) => $v === 'error');
        $expected = $domain->record_type === 'cname' ? "CNAME {$domain->host} → {$target}" : "A {$domain->host} → {$ipv4}";

        if ($answered->isEmpty()) {
            return [$domain->status, 'Could not reach any DNS resolver; will retry. Nothing is wrong with your records yet.'];
        }

        if ($answered->contains('proxied')) {
            return [DomainStatus::ProxiedDetected,
                'The record is proxied by Cloudflare (orange cloud). Set it to "DNS only" (grey cloud) so we can issue the certificate.'];
        }

        if ($answered->contains('mismatch')) {
            $seen = collect($perResolver)
                ->filter(fn ($r) => $r['verdict'] === 'mismatch')
                ->map(function ($r) {
                    $values = array_merge($r['cname'] ?? [], $r['a'] ?? []);
                    sort($values);

                    return implode(', ', $values);
                })
                ->unique()->implode('; ');

            return [DomainStatus::DnsMismatch, "Expected {$expected}, but DNS returns {$seen}."];
        }

        if ($answered->every(fn ($v) => $v === 'match')) {
            return [DomainStatus::DnsOk, null];
        }

        if ($answered->contains('match')) {
            $seenBy = collect($perResolver)->filter(fn ($r) => $r['verdict'] === 'match')->keys()->implode(', ');

            return [DomainStatus::PendingDns, "Record found by {$seenBy}; waiting for it to propagate to the other resolvers."];
        }

        return [DomainStatus::PendingDns, "No record found yet. Add {$expected}."];
    }

    /** RFC 8659 tree climbing: the closest name with CAA records decides. */
    private function checkCaa(string $host): array
    {
        $resolver = $this->resolvers->all()[0] ?? null;
        if (! $resolver) {
            return ['blocked' => false];
        }

        foreach (HostName::lineage($host) as $name) {
            $answer = $resolver->query($name, 'CAA');
            $records = $answer->values('CAA');
            if (! $records) {
                continue;
            }

            $issuers = collect($records)
                ->map(fn ($r) => preg_match('/^\d+\s+issue\s+"([^";]*)/i', $r, $m) ? strtolower(trim($m[1])) : null)
                ->filter()->values()->all();

            if (! $issuers) {
                return ['blocked' => false, 'name' => $name, 'records' => $records];
            }

            $allowed = array_intersect($issuers, config('platform.dns.allowed_caa_issuers'));

            return ['blocked' => ! $allowed, 'name' => $name, 'issuers' => $issuers, 'records' => $records];
        }

        return ['blocked' => false];
    }

    private function nextCheckAt(Domain $domain, DomainStatus $status, int $attempts): mixed
    {
        if (! $status->isChecking()) {
            return null;
        }

        $cfg = config('platform.dns');
        if (($domain->checks_started_at ?? $domain->created_at)->diffInHours(now()) >= $cfg['give_up_after_hours']) {
            return null; // the scheduler marks it expired_unverified
        }

        return now()->addSeconds($attempts < $cfg['fast_checks'] ? $cfg['fast_interval_seconds'] : $cfg['slow_interval_seconds']);
    }

    /** Called by the scheduler for domains that ran out of time. */
    public function expire(Domain $domain): void
    {
        $domain->forceFill([
            'status' => DomainStatus::ExpiredUnverified,
            'status_reason' => 'DNS was not verified within '.config('platform.dns.give_up_after_hours').' hours. Fix the record, then press "Check now".',
            'next_check_at' => null,
        ])->save();

        $this->notify($domain);
    }

    /** Email the workspace's owners, admins and developers about a domain's new status. */
    public function notifyStatusChange(Domain $domain): void
    {
        $this->notify($domain);
    }

    private function notify(Domain $domain): void
    {
        $workspace = $domain->container->workspace;
        $recipients = $workspace->members()->wherePivotIn('role', ['owner', 'admin', 'developer'])->get();
        Notification::send($recipients, new DomainStatusChanged($domain));
    }
}
