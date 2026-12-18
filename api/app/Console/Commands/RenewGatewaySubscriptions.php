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

        // Each step re-checks the row's state as it writes (a payment may land meanwhile), and one bad row never stops the run.
        $each = function ($query, \Closure $step) {
            $query->each(function (GatewaySubscription $sub) use ($step) {
                try {
                    $step($sub);
                } catch (\Throwable $e) {
                    report($e);
                    $this->warn("subscription {$sub->id}: {$e->getMessage()}");
                }
            });
        };

        // Checkouts never paid. An invoice an admin issued with payment terms stays open until it is due.
        $stale = GatewaySubscription::where('status', 'pending')->where('created_at', '<', now()->subDay())
            ->whereDoesntHave('invoices', fn ($q) => $q->where('status', 'open')->where('due_at', '>', now()));
        $each($stale, function ($sub) use ($billing, &$counts) {
            if ($billing->end($sub, 'canceled', 'checkout was never paid', fn ($q) => $q->where('status', 'pending'))) {
                $counts['stale']++;
            }
        });

        $each(GatewaySubscription::whereIn('gateway', $taka)->where('status', 'active')->with(['plan', 'scheduledPlan', 'container']),
            function (GatewaySubscription $sub) use ($billing, &$counts) {
                if ($sub->current_period_end->isPast()) {
                    if ($sub->cancel_at_period_end) {
                        $ended = $billing->end($sub, 'canceled', 'canceled at period end', fn ($q) => $q->where('status', 'active')
                            ->where('cancel_at_period_end', true)->where('current_period_end', '<=', now()));
                        $counts['ended'] += (int) $ended;
                    } elseif ($billing->markPastDue($sub)) {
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

        // In grace: make sure there is an invoice to pay (a resumed cancellation has none), or end once grace is over.
        $each(GatewaySubscription::whereIn('gateway', $taka)->where('status', 'past_due'), function (GatewaySubscription $sub) use ($billing, &$counts) {
            if ($sub->grace_ends_at?->isPast()) {
                $ended = $billing->end($sub, 'ended', 'unpaid after grace', fn ($q) => $q->where('status', 'past_due')->where('grace_ends_at', '<', now()));
                $counts['ended'] += (int) $ended;
            } elseif ($billing->issueRenewal($sub)) {
                $counts['invoiced']++;
            }
        });

        $this->info(collect($counts)->map(fn ($n, $k) => "{$k}: {$n}")->implode(', '));

        return self::SUCCESS;
    }
}
