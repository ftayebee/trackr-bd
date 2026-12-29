<?php

namespace App\Models;

use App\Enums\DomainStatus;
use App\Observers\DomainObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(DomainObserver::class)]
#[Fillable(['container_id', 'host', 'kind', 'record_type', 'expected_target', 'cdn_mode', 'status', 'status_reason', 'observed', 'check_attempts', 'checks_started_at', 'last_checked_at', 'next_check_at', 'verified_at', 'cert_expires_at'])]
class Domain extends Model
{
    use HasFactory, HasUuids;

    /** Non-persisted advice returned with the API response (e.g. ad-blocker-prone subdomain). */
    public array $warnings = [];

    protected function casts(): array
    {
        return [
            'status' => DomainStatus::class,
            'observed' => 'array',
            'checks_started_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'next_check_at' => 'datetime',
            'verified_at' => 'datetime',
            'cert_expires_at' => 'datetime',
            'over_limit_since' => 'datetime',
            'health_checked_at' => 'datetime',
            'health_failed_at' => 'datetime',
            'failing_since' => 'datetime',
        ];
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(DomainCheck::class);
    }

    /** Restart the verification window (manual "Check now" on a failed or expired domain). */
    public function restartChecks(): void
    {
        $this->forceFill([
            'status' => DomainStatus::PendingDns,
            'check_attempts' => 0,
            'checks_started_at' => now(),
            'next_check_at' => now(),
        ])->save();
    }

    public function isBuiltin(): bool
    {
        return $this->kind === 'builtin';
    }

    /**
     * The one record this domain needs in a region: its own type, or a CNAME where the region has no IPv4.
     *
     * @return array{type: string, name: string, value: string}
     */
    public function recordIn(Region $region): array
    {
        return $this->record_type === 'a' && $region->ipv4
            ? ['type' => 'A', 'name' => $this->host, 'value' => $region->ipv4]
            : ['type' => 'CNAME', 'name' => $this->host, 'value' => $region->ingress_host];
    }

    public function needsDnsChange(Region $from, Region $to): bool
    {
        return $this->recordIn($from) !== $this->recordIn($to);
    }

    /** The DNS records the customer must create, CNAME first, A as the alternative. */
    public function requiredRecords(): array
    {
        $region = $this->container->ingressRegion();
        $records = [[
            'type' => 'CNAME',
            'name' => $this->host,
            'value' => $region->ingress_host,
            'recommended' => $this->record_type === 'cname',
        ]];

        if ($region->ipv4) {
            $records[] = ['type' => 'A', 'name' => $this->host, 'value' => $region->ipv4, 'recommended' => $this->record_type === 'a'];
        }
        if ($region->ipv6) {
            $records[] = ['type' => 'AAAA', 'name' => $this->host, 'value' => $region->ipv6, 'recommended' => false];
        }

        return $records;
    }
}
