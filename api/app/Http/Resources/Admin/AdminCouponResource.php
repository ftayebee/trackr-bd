<?php

namespace App\Http\Resources\Admin;

use App\Models\Coupon;
use App\Models\CouponRedemption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Coupon */
class AdminCouponResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $redeemed = (int) ($this->redeemed_count ?? $this->redeemed()->count());

        return [
            'id' => $this->id,
            'code' => $this->code,
            'note' => $this->note,
            'type' => $this->type,
            'value' => $this->value,
            'currency' => $this->currency,
            'label' => $this->label(),
            'max_redemptions' => $this->max_redemptions,
            'redeemed_count' => $redeemed,
            'new_customers_only' => $this->new_customers_only,
            'active' => $this->active,
            'starts_at' => $this->starts_at,
            'expires_at' => $this->expires_at,
            'state' => match (true) {
                ! $this->active => 'off',
                (bool) $this->expires_at?->isPast() => 'expired',
                $this->max_redemptions !== null && $redeemed >= $this->max_redemptions => 'used_up',
                (bool) $this->starts_at?->isFuture() => 'scheduled',
                default => 'live',
            },
            'created_at' => $this->created_at,
            // Who paid with it, newest first: only on the coupon's own page.
            'redemptions' => $this->whenLoaded('redeemed', fn () => $this->redeemed->map(fn (CouponRedemption $r) => [
                'id' => $r->id,
                'workspace' => $r->workspace ? ['id' => $r->workspace->id, 'name' => $r->workspace->name] : null,
                'gateway' => $r->gateway,
                'currency' => $r->currency,
                'full_minor' => $r->full_minor,
                'discount_minor' => $r->discount_minor,
                'invoice' => $r->invoice ? ['id' => $r->invoice->id, 'number' => $r->invoice->number] : null,
                'redeemed_at' => $r->redeemed_at,
            ])->all()),
        ];
    }
}
