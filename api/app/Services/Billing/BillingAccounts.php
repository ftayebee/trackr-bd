<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Container;
use App\Models\Workspace;
use Illuminate\Validation\ValidationException;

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
        $email = mb_strtolower(trim($email));
        $existing = BillingAccount::where('email', $email)->first();
        if ($existing && $existing->id !== $workspace->billing_account_id && $this->paysForOthers($existing, $workspace)
            && ! $workspace->members()->whereRaw('lower(email) = ?', [$email])->exists()) {
            // Adopting another customer's account would send their receipts here and let this
            // workspace's checkouts pass as that customer. Sharing needs the email to be a member's.
            throw ValidationException::withMessages(['email' => 'This email already pays for another Trackr customer. Use an email of someone in this workspace, or contact support to link the accounts.']);
        }

        return $this->link($workspace, $email, $workspace->name);
    }

    private function paysForOthers(BillingAccount $account, Workspace $workspace): bool
    {
        return Workspace::where('billing_account_id', $account->id)->where('id', '!=', $workspace->id)->exists()
            || Container::withTrashed()->where('billing_account_id', $account->id)->where('workspace_id', '!=', $workspace->id)->exists()
            || $account->customer()->exists();
    }

    private function link(Workspace $workspace, string $email, ?string $name): BillingAccount
    {
        $account = BillingAccount::firstOrCreate(['email' => mb_strtolower(trim($email))], ['name' => $name]);
        $workspace->forceFill(['billing_account_id' => $account->id])->save();
        $workspace->setRelation('billingAccount', $account);

        return $account;
    }
}
