<?php

namespace App\Models;

use App\Casts\PreciseDateTime;
use App\Services\Billing\SubscriptionMapper;
use Laravel\Paddle\Subscription as CashierSubscription;

/** Cashier's subscription with our columns: the last applied webhook time and the suspension flag. */
class Subscription extends CashierSubscription
{
    protected function casts(): array
    {
        return [
            'last_event_at' => PreciseDateTime::class,
            'paused_by_suspension' => 'boolean',
            'next_billed_at' => 'datetime',
            'scheduled_for' => 'datetime',
        ];
    }

    /** The plan price this subscription bills (its first item). */
    public function planPrice(): ?PlanPrice
    {
        $priceId = $this->relationLoaded('items') ? $this->items->first()?->price_id : $this->items()->value('price_id');

        return $priceId ? PlanPrice::with('plan')->where('paddle_price_id', $priceId)->first() : null;
    }

    public function scheduledPrice(): ?PlanPrice
    {
        return $this->scheduled_price_id ? PlanPrice::with('plan')->where('paddle_price_id', $this->scheduled_price_id)->first() : null;
    }

    /** The account (workspace) this subscription bills, from its "workspace:<uuid>" type. */
    public function workspaceId(): ?string
    {
        return str_starts_with($this->type, 'workspace:') ? substr($this->type, 10) : null;
    }

    public function isLive(): bool
    {
        return in_array($this->status, SubscriptionMapper::LIVE, true);
    }

    /** Monthly recurring revenue from this subscription: paying statuses only. */
    public function mrrCents(?PlanPrice $price = null): int
    {
        if (! in_array($this->status, ['active', 'trialing', 'past_due'], true)) {
            return 0;
        }

        return ($price ?? $this->planPrice())?->monthlyCents() ?? 0;
    }

    public function paddleUrl(): string
    {
        return 'https://'.(config('cashier.sandbox') ? 'sandbox-' : '').'vendors.paddle.com/subscriptions-v2/'.$this->paddle_id;
    }
}
