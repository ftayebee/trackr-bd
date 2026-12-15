<?php

namespace Tests\Support;

use App\Models\GatewayInvoice;
use App\Models\GatewayPaymentAttempt;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Services\Payments\Payer;

trait MakesGatewayInvoices
{
    /** A pending taka subscription for a fresh container, its first open invoice and one started attempt. */
    protected function gatewayAttempt(string $gateway, int $amountMinor = 50000, string $currency = 'BDT'): GatewayPaymentAttempt
    {
        [, $ws] = $this->userWithWorkspace();
        $container = $this->makeContainer($ws);
        $plan = Plan::where('code', 'pro')->first();
        $sub = GatewaySubscription::create([
            'container_id' => $container->id, 'workspace_id' => $ws->id, 'plan_id' => $plan->id, 'interval' => 'month',
            'gateway' => $gateway, 'currency' => $currency, 'amount_minor' => $amountMinor, 'status' => 'pending',
        ]);
        $invoice = GatewayInvoice::create([
            'gateway_subscription_id' => $sub->id, 'workspace_id' => $ws->id, 'container_id' => $container->id,
            'plan_id' => $plan->id, 'interval' => 'month', 'currency' => $currency, 'amount_minor' => $amountMinor,
            'status' => 'open', 'period_start' => now(), 'period_end' => now()->addMonth(), 'due_at' => now(),
        ]);

        return GatewayPaymentAttempt::create([
            'gateway_invoice_id' => $invoice->id, 'gateway' => $gateway, 'tran_id' => GatewayPaymentAttempt::newTranId($gateway),
        ]);
    }

    protected function payer(): Payer
    {
        return new Payer('Ada Lovelace', 'ada@example.test', '01700000000', 'BD');
    }
}
