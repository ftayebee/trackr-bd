<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One account's use of a coupon: written when a checkout starts with the code, and redeemed (redeemed_at)
 * when that checkout's payment arrives. An account redeems a code once.
 */
#[Fillable([
    'coupon_id', 'workspace_id', 'gateway', 'currency', 'full_minor', 'discount_minor',
    'gateway_subscription_id', 'gateway_invoice_id', 'external_id', 'redeemed_at',
])]
class CouponRedemption extends Model
{
    protected function casts(): array
    {
        return ['full_minor' => 'integer', 'discount_minor' => 'integer', 'redeemed_at' => 'datetime'];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(GatewayInvoice::class, 'gateway_invoice_id');
    }
}
