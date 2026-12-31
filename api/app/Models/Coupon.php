<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A code that takes a percentage or a fixed amount off the first payment of a new subscription.
 * Renewals are billed at the plan's price.
 */
#[Fillable(['code', 'note', 'type', 'value', 'currency', 'max_redemptions', 'new_customers_only', 'active', 'starts_at', 'expires_at'])]
class Coupon extends Model
{
    public const TYPES = ['percent', 'fixed'];

    public const CURRENCIES = ['BDT', 'USD'];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'max_redemptions' => 'integer',
            'new_customers_only' => 'boolean',
            'active' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** Codes are stored and compared in capitals, without spaces around them. */
    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** Redemptions whose payment arrived. */
    public function redeemed(): HasMany
    {
        return $this->redemptions()->whereNotNull('redeemed_at');
    }

    /**
     * What the code takes off an amount, in minor units. A percentage of a taka price is rounded to whole taka.
     * A fixed amount only applies to its own currency (0 for any other).
     */
    public function discountFor(int $amountMinor, string $currency): int
    {
        if ($this->type === 'fixed') {
            return $this->currency === $currency ? $this->value : 0;
        }
        $off = $amountMinor * $this->value / 100;

        return $currency === 'BDT' ? (int) round($off / 100) * 100 : (int) round($off);
    }

    /** "20% off" or "BDT 200.00 off". */
    public function label(): string
    {
        return ($this->type === 'percent' ? "{$this->value}%" : Money::format($this->value, (string) $this->currency)).' off';
    }
}
