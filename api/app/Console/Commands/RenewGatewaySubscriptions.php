<?php

namespace App\Console\Commands;

use App\Models\GatewaySubscription;
use App\Services\Payments\GatewayRegistry;
use App\Services\Payments\LocalBilling;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payments:renew')]
#[Description('Invoice taka subscriptions before their period ends, start grace when unpaid, and end them after grace')]
class RenewGatewaySubscriptions extends Command
{
    public function handle(LocalBilling $billing, GatewayRegistry $registry): int
    {
        $taka = array_values(array_filter(array_keys(GatewayRegistry::DRIVERS), fn ($key) => $registry->get($key)->renews() === 'invoice'));
        $counts = ['stale' => 0, 'invoiced' => 0, 'renewed' => 0, 'past_due' => 0, 'ended' => 0];

        // Checkouts never paid.
        GatewaySubscription::where('status', 'pending')->where('created_at', '<', now()->subDay())->each(function ($sub) use ($billing, &$counts) {
            $billing->end($sub, 'canceled', 'checkout was never paid');
            $counts['stale']++;
        });

        GatewaySubscription::whereIn('gateway', $taka)->where('status', 'active')->with(['plan', 'scheduledPlan', 'container'])
            ->each(function (GatewaySubscription $sub) use ($billing, &$counts) {
                if ($sub->current_period_end->isPast()) {
                    if ($sub->cancel_at_period_end) {
                        $billing->end($sub, 'canceled', 'canceled at period end');
                        $counts['ended']++;
                    } else {
                        $billing->markPastDue($sub);
                        $counts['past_due']++;
                    }

                    return;
                }
                // A renewal paid early starts its plan when its period does.
                $billing->syncPlan($sub);
                $counts['renewed']++;
                if ($sub->current_period_end->lte(now()->addDays((int) config('payments.invoice_days_before', 7))) && $billing->issueRenewal($sub)) {
                    $counts['invoiced']++;
                }
            });

        GatewaySubscription::whereIn('gateway', $taka)->where('status', 'past_due')->where('grace_ends_at', '<', now())
            ->each(function (GatewaySubscription $sub) use ($billing, &$counts) {
                $billing->end($sub, 'ended', 'unpaid after grace');
                $counts['ended']++;
            });

        $this->info(collect($counts)->map(fn ($n, $k) => "{$k}: {$n}")->implode(', '));

        return self::SUCCESS;
    }
}
