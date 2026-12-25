<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\Workspace;

/**
 * Decides which workspace a Paddle transaction belongs to. custom_data is set by whoever opened the
 * checkout, so it is only believed when the payer is that workspace's billing account; a subscription's
 * workspace is checked the same way.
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

        $sub = Subscription::where('paddle_id', $data['subscription_id'] ?? '')->first();
        $workspace = Workspace::find($sub?->workspaceId() ?? $custom['workspace_id'] ?? null);
        if ($workspace && (int) $workspace->billing_account_id === $payer) {
            $t->forceFill(['workspace_id' => $workspace->id])->save();
        }
    }

    public static function payerOf(Transaction $t): ?BillingAccount
    {
        return $t->billable instanceof BillingAccount ? $t->billable : null;
    }
}
