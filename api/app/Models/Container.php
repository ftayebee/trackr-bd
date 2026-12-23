<?php

namespace App\Models;

use App\Enums\ContainerStatus;
use App\Observers\ContainerObserver;
use App\Services\Billing\SubscriptionMapper;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        });
    }

    protected function casts(): array
    {
        return [
            'gtm_config' => 'encrypted',
            'status' => ContainerStatus::class,
            'provisioned_at' => 'datetime',
            'first_request_at' => 'datetime',
            'setup_progress' => 'array',
            'runtime' => 'array',
            'host_port' => 'integer',
            'comped_until' => 'datetime',
            'request_limit_override' => 'integer',
            'domain_limit_override' => 'integer',
            'plan_ending_notified_for' => 'datetime',
            'period_started_at' => 'datetime',
            'period_ends_at' => 'datetime',
            'period_requests' => 'integer',
            'grace_started_at' => 'datetime',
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

    /** Monthly requests allowed: the admin's override, else the plan's. */
    public function requestLimit(): int
    {
        return (int) ($this->request_limit_override ?? $this->plan?->request_limit ?? 0);
    }

    /** Custom domains allowed: the admin's override, else the plan's. */
    public function domainLimit(): int
    {
        return (int) ($this->domain_limit_override ?? $this->plan?->domain_limit ?? 0);
    }

    public function hasCustomLimits(): bool
    {
        return $this->request_limit_override !== null || $this->domain_limit_override !== null;
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function compedPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'comped_plan_id');
    }

    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    /** The Cashier subscription type that bills this container. */
    public function subscriptionType(): string
    {
        return "container:{$this->id}";
    }

    /** The container's live (active, trialing, past due or paused) subscription, if any. */
    public function liveSubscription(): ?Subscription
    {
        return Subscription::where('type', $this->subscriptionType())
            ->whereIn('status', SubscriptionMapper::LIVE)
            ->latest('id')->first();
    }

    public function gatewaySubscriptions(): HasMany
    {
        return $this->hasMany(GatewaySubscription::class);
    }

    /** The container's live (active or past due) subscription with a gateway other than Paddle. */
    public function gatewaySubscription(): ?GatewaySubscription
    {
        return $this->gatewaySubscriptions()->whereIn('status', GatewaySubscription::LIVE)->latest('id')->first();
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function builtinHost(): string
    {
        return sprintf('%s.%s', $this->public_id, $this->region->ingress_host);
    }

    /** The host of this container's GTM preview server (PREVIEW_SERVER_URL), served by the gateway. */
    public function previewHost(): string
    {
        return sprintf('%s-preview.%s', $this->public_id, $this->region->ingress_host);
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
     * A new container in a workspace, on the default plan and awaiting its GTM config, with its built-in
     * domain already active. Used by the dashboard and by admin customer invitations.
     */
    public static function openIn(Workspace $workspace, string $name, ?string $regionCode = null): self
    {
        return DB::transaction(function () use ($workspace, $name, $regionCode) {
            $region = Region::where('code', $regionCode ?? Settings::get('defaults.region'))->firstOrFail();
            $container = $workspace->containers()->create([
                'name' => $name,
                'region_id' => $region->id,
                'plan_id' => (Plan::where('code', Settings::get('defaults.plan'))->first() ?? Plan::default())->id,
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
