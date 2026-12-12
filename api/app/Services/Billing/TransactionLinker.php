<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Container;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\Workspace;

/**
 * Decides which workspace (and container) a Paddle transaction belongs to. custom_data is set by
 * whoever opened the checkout, so it is only believed when the payer is that workspace's (or that
 * container's) billing account; a subscription's container is checked the same way.
 */
class TransactionLinker
{
    public function link(Transaction $t, array $data): void
    {
        if ($t->workspace_id) {
            return; // created by an admin (manual invoice) or already linked
        }
        $payer = (int) $t->billable_id;
        $custom = $data['custom_data'] ?? [];

        $container = null;
        if ($sub = Subscription::where('paddle_id', $data['subscription_id'] ?? '')->first()) {
            $container = Container::withTrashed()->with('workspace')->find($sub->containerId());
        } elseif (! empty($custom['container_id'])) {
            $container = Container::withTrashed()->with('workspace')->find($custom['container_id']);
            if ($container && $container->workspace_id !== ($custom['workspace_id'] ?? null)) {
                $container = null;
            }
        }

        if ($container && in_array($payer, array_map('intval', array_filter([$container->billing_account_id, $container->workspace?->billing_account_id])), true)) {
            $t->forceFill(['workspace_id' => $container->workspace_id, 'container_id' => $container->id])->save();

            return;
        }

        $workspace = Workspace::find($custom['workspace_id'] ?? null);
        if ($workspace && (int) $workspace->billing_account_id === $payer) {
            $t->forceFill(['workspace_id' => $workspace->id])->save();
        }
    }

    public static function payerOf(Transaction $t): ?BillingAccount
    {
        return $t->billable instanceof BillingAccount ? $t->billable : null;
    }
}
