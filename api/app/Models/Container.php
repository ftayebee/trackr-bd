<?php

namespace App\Models;

use App\Enums\ContainerStatus;
use App\Enums\DomainStatus;
use App\Observers\ContainerObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[ObservedBy(ContainerObserver::class)]
#[Fillable(['workspace_id', 'region_id', 'plan_id', 'name', 'gtm_config', 'gtm_container_id', 'status', 'status_reason', 'limit_state', 'provisioned_at', 'runtime'])]
#[Hidden(['gtm_config', 'api_key_hash'])]
class Container extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Container $container) {
            $container->public_id ??= self::newPublicId();
            // A container is always on its account's plan.
            $container->plan_id = Workspace::whereKey($container->workspace_id)->value('plan_id') ?? $container->plan_id;
        });
    }

    protected function casts(): array
    {
        return [
            'gtm_config' => 'encrypted',
            'status' => ContainerStatus::class,
            'provisioned_at' => 'datetime',
            'first_request_at' => 'datetime',
            'first_event_at' => 'datetime',
            'setup_progress' => 'array',
            'geo_headers' => 'boolean',
            'runtime' => 'array',
            'host_port' => 'integer',
            'domain_limit_override' => 'integer',
            'period_started_at' => 'datetime',
            'period_ends_at' => 'datetime',
            'period_requests' => 'integer',
            'domains_grace_until' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** The retired region whose addresses this container still uses, if it was opened in one. */
    public function addressRegion(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'address_region_id');
    }

    /**
     * The region whose addresses this container is reached at: its own, or the retired one it was opened in.
     * Hosts and DNS records come from here, so a container taken over from a retired region keeps them.
     */
    public function ingressRegion(): Region
    {
        if ($this->address_region_id === null) {
            return $this->region;
        }
        if (! $this->relationLoaded('addressRegion')) {
            $this->setRelation('addressRegion', Region::find($this->address_region_id));
        }

        return $this->addressRegion;
    }

    /** Monthly requests of the account this container shares: requests are pooled across the workspace. */
    public function requestLimit(): int
    {
        return $this->workspace?->requestLimit() ?? 0;
    }

    /** Custom domains allowed: the admin's override, else the plan's. */
    public function domainLimit(): int
    {
        return (int) ($this->domain_limit_override ?? $this->plan?->domain_limit ?? 0);
    }

    public function hasCustomLimits(): bool
    {
        return $this->domain_limit_override !== null || $this->workspace?->request_limit_override !== null;
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function gatewaySubscriptions(): HasMany
    {
        return $this->hasMany(GatewaySubscription::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    /** This row re-read and locked, so of two requests the second sees what the first did. Only inside a transaction. */
    public function lockFresh(): self
    {
        return self::query()->lockForUpdate()->findOrFail($this->id);
    }

    /** The latest region move that is not closed: running, waiting for DNS, or failed. */
    public function openMove(): HasOne
    {
        return $this->hasOne(ContainerMove::class)->ofMany(['id' => 'max'], fn ($query) => $query->whereNull('closed_at'));
    }

    /** Custom domains that need a new DNS record after a region move and are not active again yet. */
    public function waitingDomains(): HasMany
    {
        return $this->domains()->whereNotNull('container_move_id')
            ->whereNotIn('status', [DomainStatus::Active, DomainStatus::OverLimit])->orderBy('host');
    }

    /** Why a paused container may not be resumed yet, or null. */
    public function resumeBlocked(): ?string
    {
        return match (true) {
            (bool) $this->openMove?->isInFlight() => 'move_in_progress',
            $this->waitingDomains->isNotEmpty() => 'dns_pending',
            default => null,
        };
    }

    /** Its built-in host, in its own region or in another one. */
    public function builtinHost(?Region $region = null): string
    {
        return sprintf('%s.%s', $this->public_id, ($region ?? $this->ingressRegion())->ingress_host);
    }

    /** The host of this container's GTM preview server (PREVIEW_SERVER_URL), served by the gateway. */
    public function previewHost(?Region $region = null): string
    {
        return sprintf('%s-preview.%s', $this->public_id, ($region ?? $this->ingressRegion())->ingress_host);
    }

    /** Every gateway host of this container, for cleanup on delete: its domains and its preview host. */
    public function routeHosts(): array
    {
        return [...$this->domains()->pluck('host')->all(), $this->previewHost()];
    }

    /** Rotate the container API key (used by CMS plugins). Returns the plain key once. */
    public function rotateApiKey(): string
    {
        $key = 'ctk_'.Str::random(40);
        $this->forceFill(['api_key_hash' => hash('sha256', $key), 'api_key_hint' => substr($key, -4)])->save();

        return $key;
    }

    /** 8 lowercase alphanumerics, like Stape's container ids. */
    /**
     * A new container in a workspace, on its account's plan and awaiting its GTM config, with its built-in
     * domain already active. Used by the dashboard and by admin customer invitations.
     */
    public static function openIn(Workspace $workspace, string $name, ?string $regionCode = null): self
    {
        return DB::transaction(function () use ($workspace, $name, $regionCode) {
            $region = $regionCode === null ? Region::forNewContainers() : Region::where('code', $regionCode)->firstOrFail();
            $container = $workspace->containers()->create([
                'name' => $name,
                'region_id' => $region->id,
                'plan_id' => $workspace->plan_id ?? Plan::forNewAccounts()->id,
                'status' => ContainerStatus::AwaitingConfig,
            ]);

            $container->domains()->create([
                'host' => $container->builtinHost(),
                'kind' => 'builtin',
                'expected_target' => $region->ingress_host,
                'status' => 'active',
                'verified_at' => now(),
            ]);

            return $container;
        });
    }

    public static function newPublicId(): string
    {
        do {
            $id = strtolower(Str::random(8));
        } while (! preg_match('/^[a-z][a-z0-9]{7}$/', $id) || self::withTrashed()->where('public_id', $id)->exists());

        return $id;
    }
}
