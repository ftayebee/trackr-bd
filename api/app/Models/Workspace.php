<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Services\Billing\SubscriptionMapper;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

#[Fillable(['name', 'owner_id', 'region_scope', 'billing_country'])]
class Workspace extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'suspended_at' => 'datetime',
            'blocked_at' => 'datetime',
            'comped_until' => 'datetime',
            'plan_ending_notified_for' => 'datetime',
            'request_limit_override' => 'integer',
            'container_limit_override' => 'integer',
            'period_started_at' => 'datetime',
            'period_ends_at' => 'datetime',
            'period_requests' => 'integer',
            'grace_started_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Workspace $workspace) {
            $workspace->plan_id ??= Plan::forNewAccounts()->id;
        });
    }

    /** The account's plan: it covers every container in the workspace. */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function compedPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'comped_plan_id');
    }

    /** Monthly requests for the whole account, shared by its containers: the admin's custom limit, else the plan's. */
    public function requestLimit(): int
    {
        return (int) ($this->request_limit_override ?? $this->plan?->request_limit ?? 0);
    }

    /** How many containers the account may have: the admin's custom count, else the plan's; null means no limit. */
    public function containerLimit(): ?int
    {
        return $this->container_limit_override ?? $this->plan?->container_limit;
    }

    /** Whether the plan allows one more container. */
    public function canAddContainer(): bool
    {
        $limit = $this->containerLimit();

        return $limit === null || $this->containers()->count() < $limit;
    }

    /** The Cashier subscription type that bills this account. */
    public function subscriptionType(): string
    {
        return "workspace:{$this->id}";
    }

    /** The account's live (active, trialing, past due or paused) Paddle subscription, if any. */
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

    /** The account's live (active or past due) subscription with a gateway other than Paddle. */
    public function gatewaySubscription(): ?GatewaySubscription
    {
        return $this->gatewaySubscriptions()->whereIn('status', GatewaySubscription::LIVE)->latest('id')->first();
    }

    /** Whether something pays for this account now. */
    public function isPaying(): bool
    {
        return $this->liveSubscription() !== null || $this->gatewaySubscription() !== null;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')->withPivot('role')->withTimestamps();
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(WorkspaceInvitation::class);
    }

    public function billingAccount(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class);
    }

    /** Where invoices go: the linked billing account's email, else the owner's. */
    public function billingEmail(): string
    {
        return $this->billingAccount?->email ?? $this->owner->email;
    }

    /** Members who get billing-type email: owners and billing members. */
    public function billingContacts(): Collection
    {
        return $this->members()->wherePivotIn('role', [WorkspaceRole::Owner->value, WorkspaceRole::Billing->value])->get();
    }

    /** Custom plans offered to this customer only. */
    public function customPlans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class, 'plan_workspace')->withTimestamps();
    }

    public function containers(): HasMany
    {
        return $this->hasMany(Container::class);
    }

    public function addMember(User $user, WorkspaceRole $role): void
    {
        $this->members()->syncWithoutDetaching([$user->id => ['role' => $role->value]]);
    }

    /** Create a workspace with its owner as first member. */
    public static function createFor(User $owner, string $name): self
    {
        $workspace = self::create(['name' => $name, 'owner_id' => $owner->id]);
        $workspace->addMember($owner, WorkspaceRole::Owner);

        if (! $owner->current_workspace_id) {
            $owner->forceFill(['current_workspace_id' => $workspace->id])->save();
        }

        return $workspace;
    }
}
