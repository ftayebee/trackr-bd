<?php

namespace App\Console\Commands;

use App\Models\BillingAccount;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Services\Billing\PaddleClient;
use App\Services\Billing\SubscriptionMapper;
use App\Services\Billing\TransactionLinker;
use App\Support\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Laravel\Paddle\Cashier;

#[Signature('billing:sync')]
#[Description('Reconcile subscriptions and the last 90 days of transactions from Paddle (safe to re-run)')]
class BillingSync extends Command
{
    public function handle(PaddleClient $paddle, SubscriptionMapper $mapper): int
    {
        if (! PaddleClient::configured()) {
            $this->warn('Paddle is not configured: set PADDLE_API_KEY in api/.env.');

            return self::FAILURE;
        }

        $subs = 0;
        foreach ($paddle->listSubscriptions() as $data) {
            if ($this->syncSubscription($paddle, $mapper, $data)) {
                $subs++;
            }
        }

        $txns = 0;
        foreach ($paddle->listTransactions(['billed_at[GTE]' => now()->subDays(90)->toIso8601ZuluString()]) as $data) {
            if ($this->syncTransaction($paddle, $data)) {
                $txns++;
            }
        }

        Settings::put('billing.last_sync_at', now()->toIso8601String());
        $this->info("Synced {$subs} subscription(s) and {$txns} transaction(s).");

        return self::SUCCESS;
    }

    private function syncSubscription(PaddleClient $paddle, SubscriptionMapper $mapper, array $data): bool
    {
        $billable = $this->billable($paddle, $data['customer_id'] ?? null);
        if (! $billable) {
            return false;
        }

        $sub = Subscription::firstOrNew(['paddle_id' => $data['id']]);
        $sub->forceFill([
            'billable_type' => $billable->getMorphClass(),
            'billable_id' => $billable->getKey(),
            'type' => $sub->type ?? ($data['custom_data']['subscription_type'] ?? Subscription::DEFAULT_TYPE),
            'status' => $data['status'],
            'trial_ends_at' => $data['status'] === Subscription::STATUS_TRIALING && ! empty($data['next_billed_at']) ? Carbon::parse($data['next_billed_at'], 'UTC') : null,
            'next_billed_at' => ! empty($data['next_billed_at']) ? Carbon::parse($data['next_billed_at'], 'UTC') : null,
            'paused_at' => ! empty($data['paused_at']) ? Carbon::parse($data['paused_at'], 'UTC') : null,
            'ends_at' => ! empty($data['canceled_at']) ? Carbon::parse($data['canceled_at'], 'UTC')
                : (($data['scheduled_change']['action'] ?? null) === 'cancel' ? Carbon::parse($data['scheduled_change']['effective_at'], 'UTC') : null),
        ])->save();

        $prices = [];
        foreach ($data['items'] ?? [] as $item) {
            $prices[] = $item['price']['id'];
            $sub->items()->updateOrCreate(['price_id' => $item['price']['id']], [
                'product_id' => $item['price']['product_id'], 'status' => $item['status'], 'quantity' => $item['quantity'] ?? 1,
            ]);
        }
        $sub->items()->whereNotIn('price_id', $prices)->delete();

        $mapper->apply($sub->refresh(), $data['custom_data'] ?? [], Carbon::parse($data['updated_at'] ?? now())->utc());

        return true;
    }

    private function syncTransaction(PaddleClient $paddle, array $data): bool
    {
        if (empty($data['billed_at']) || ! ($billable = $this->billable($paddle, $data['customer_id'] ?? null))) {
            return false;
        }

        $t = Transaction::updateOrCreate(['paddle_id' => $data['id']], [
            'billable_type' => $billable->getMorphClass(),
            'billable_id' => $billable->getKey(),
            'paddle_subscription_id' => $data['subscription_id'] ?? null,
            'invoice_number' => $data['invoice_number'] ?? null,
            'status' => $data['status'],
            'total' => $data['details']['totals']['total'] ?? '0',
            'tax' => $data['details']['totals']['tax'] ?? '0',
            'currency' => $data['currency_code'] ?? 'USD',
            'billed_at' => Carbon::parse($data['billed_at'], 'UTC'),
        ]);
        app(TransactionLinker::class)->link($t, $data);

        return true;
    }

    /** The billing account for a Paddle customer, recreated from Paddle when it is missing locally. */
    private function billable(PaddleClient $paddle, ?string $customerId): ?BillingAccount
    {
        if (! $customerId) {
            return null;
        }
        if ($billable = Cashier::findBillable($customerId)) {
            return $billable;
        }

        $customer = $paddle->getCustomer($customerId);
        if (empty($customer['email'])) {
            return null;
        }
        $account = BillingAccount::firstOrCreate(['email' => mb_strtolower($customer['email'])], ['name' => $customer['name'] ?? null]);
        if (! $account->customer) {
            $account->customer()->create(['paddle_id' => $customerId, 'name' => $customer['name'] ?? '', 'email' => $customer['email']]);
        }

        return $account->fresh();
    }
}
