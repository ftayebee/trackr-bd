<?php

namespace App\Models;

use App\Support\BillingPeriods;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'request_limit', 'domain_limit', 'container_limit', 'log_retention_days', 'replicas', 'features', 'sort', 'public', 'price_bdt_month', 'price_bdt_year'])]
class Plan extends Model
{
    protected function casts(): array
    {
        return ['container_limit' => 'integer', 'features' => 'array', 'public' => 'boolean', 'retired_at' => 'datetime'];
    }

    public static function default(): self
    {
        return self::where('code', 'free')->firstOrFail();
    }

    /** The plan a new account starts on: the admin's default (Settings → defaults.plan), else Free. */
    public static function forNewAccounts(): self
    {
        return self::where('code', Settings::get('defaults.plan'))->first() ?? self::default();
    }

    /**
     * The plan's price in poisha for a taka gateway, or null when it has no monthly taka price. Longer periods are the
     * monthly price × months less the period's discount (BillingPeriods), whether or not the period is still on offer,
     * so subscriptions already on it renew.
     */
    public function bdtPrice(string $interval): ?int
    {
        if ($this->price_bdt_month === null || ! isset(BillingPeriods::MONTHS[$interval])) {
            return null;
        }

        // Monthly is the admin's price as entered (poisha included); longer periods are worked out in whole taka.
        return $interval === 'month' ? (int) $this->price_bdt_month : BillingPeriods::takaPoisha((int) $this->price_bdt_month, $interval);
    }

    /** Customers a hidden (custom) plan is offered to: they see it in their plan picker and can buy it. */
    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'plan_workspace')->withTimestamps();
    }

    /** Plans a workspace may choose: on sale to everyone, or offered to it; never retired. */
    public function scopeAvailableTo(Builder $query, ?Workspace $workspace): Builder
    {
        return $query->whereNull('retired_at')->where(function (Builder $q) use ($workspace) {
            $q->where('public', true);
            if ($workspace) {
                $q->orWhereHas('workspaces', fn (Builder $w) => $w->whereKey($workspace->getKey()));
            }
        });
    }

    /** Whether a workspace may choose this plan (Free always). */
    public function isAvailableTo(?Workspace $workspace): bool
    {
        return $this->isFree() || self::whereKey($this->id)->availableTo($workspace)->exists();
    }

    public function containers(): HasMany
    {
        return $this->hasMany(Container::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PlanPrice::class);
    }

    public function activePrices(): HasMany
    {
        return $this->prices()->where('active', true);
    }

    public function activePrice(string $interval): ?PlanPrice
    {
        $prices = $this->relationLoaded('activePrices') ? $this->activePrices : $this->activePrices()->get();

        return $prices->firstWhere('interval', $interval);
    }

    /** The plan whose current or past Paddle price this is. */
    public static function forPaddlePrice(?string $priceId): ?self
    {
        return $priceId ? PlanPrice::where('paddle_price_id', $priceId)->first()?->plan : null;
    }

    public function isFree(): bool
    {
        return $this->code === 'free';
    }
}
