<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'request_limit', 'domain_limit', 'log_retention_days', 'replicas', 'features', 'sort', 'public'])]
class Plan extends Model
{
    protected function casts(): array
    {
        return ['features' => 'array', 'public' => 'boolean', 'retired_at' => 'datetime'];
    }

    public static function default(): self
    {
        return self::where('code', 'free')->firstOrFail();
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
