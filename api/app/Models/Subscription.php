<?php

namespace App\Models;

use Laravel\Paddle\Subscription as CashierSubscription;

/** Cashier's subscription with our columns: the last applied webhook time and the suspension flag. */
class Subscription extends CashierSubscription
{
    protected function casts(): array
    {
        return [
            'last_event_at' => 'datetime',
            'paused_by_suspension' => 'boolean',
        ];
    }
}
