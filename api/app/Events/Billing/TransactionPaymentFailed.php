<?php

namespace App\Events\Billing;

use Illuminate\Foundation\Events\Dispatchable;

/** Paddle's transaction.payment_failed (Cashier has no event for it). */
class TransactionPaymentFailed
{
    use Dispatchable;

    public function __construct(public array $payload) {}
}
