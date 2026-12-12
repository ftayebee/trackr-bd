<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Paddle\Transaction as CashierTransaction;

/** Cashier's transaction plus the workspace and container it belongs to, and refund state. */
class Transaction extends CashierTransaction
{
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class)->withTrashed();
    }
}
