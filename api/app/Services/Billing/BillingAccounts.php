<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Workspace;

class BillingAccounts
{
    /** The workspace's billing account, created for its owner's email on first use. */
    public function forWorkspace(Workspace $workspace): BillingAccount
    {
        if ($workspace->billing_account_id && $account = $workspace->billingAccount) {
            return $account;
        }

        return $this->link($workspace, $workspace->owner->email, $workspace->name);
    }

    /** Bill this workspace to another email: finds or creates that email's account and re-links. */
    public function setBillingEmail(Workspace $workspace, string $email): BillingAccount
    {
        return $this->link($workspace, $email, $workspace->name);
    }

    private function link(Workspace $workspace, string $email, ?string $name): BillingAccount
    {
        $account = BillingAccount::firstOrCreate(['email' => mb_strtolower(trim($email))], ['name' => $name]);
        $workspace->forceFill(['billing_account_id' => $account->id])->save();
        $workspace->setRelation('billingAccount', $account);

        return $account;
    }
}
