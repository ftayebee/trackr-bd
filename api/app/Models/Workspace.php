<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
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
        return ['suspended_at' => 'datetime'];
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
