<?php

namespace App\Services\Billing;

use App\Models\BillingAccount;
use App\Models\Container;
use App\Models\Plan;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use App\Support\AdminAudit;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Admin-made invoices: Paddle manually-collected transactions, emailed by Paddle with a pay link.
 * "one_off" bills custom lines; "container_plan" bills a plan price and, once paid, Paddle turns
 * it into an invoiced subscription that maps onto the container like a card subscription.
 */
class ManualInvoices
{
    public function __construct(private readonly PaddleClient $paddle, private readonly SubscriptionManager $subscriptions) {}

    /** @return array{transaction_id: string, checkout_url: ?string} */
    public function create(array $data, User $by): array
    {
        $workspace = Workspace::findOrFail($data['workspace_id']);
        $country = strtoupper((string) (($data['country_code'] ?? null) ?: $workspace->billing_country));
        if (strlen($country) !== 2) {
            throw ValidationException::withMessages(['country_code' => 'Paddle needs the customer\'s country to bill an invoice. This workspace has none on file: choose one.']);
        }
        $account = BillingAccount::firstOrCreate(['email' => mb_strtolower(trim($data['billing_email']))], ['name' => $workspace->name]);
        $customer = $account->customer ?? $account->createAsCustomer();

        $container = null;
        if ($data['kind'] === 'container_plan') {
            $container = Container::where('workspace_id', $workspace->id)->find($data['container_id']);
            if (! $container) {
                throw ValidationException::withMessages(['container_id' => 'That container is not in this customer\'s workspace.']);
            }
            if ($container->liveSubscription()) {
                throw ValidationException::withMessages(['container_id' => 'This container already has a subscription. Change its plan instead.']);
            }
            $plan = Plan::where('code', $data['plan'])->firstOrFail();
            $price = $this->subscriptions->priceFor($plan, $data['interval']);
            $items = [['price_id' => $price->paddle_price_id, 'quantity' => 1]];
            $custom = [
                'workspace_id' => $workspace->id, 'container_id' => $container->id,
                'plan_id' => $plan->id, 'subscription_type' => $container->subscriptionType(),
            ];
        } else {
            $items = array_map(fn (array $line) => [
                'quantity' => (int) ($line['quantity'] ?? 1),
                'price' => [
                    'description' => $line['description'],
                    'unit_price' => ['amount' => (string) (int) $line['amount_cents'], 'currency_code' => 'USD'],
                    'product' => ['name' => $line['description'], 'tax_category' => 'standard'],
                ],
            ], $data['items']);
            $custom = ['workspace_id' => $workspace->id];
        }

        $txn = $this->paddle->createTransaction([
            'customer_id' => $customer->paddle_id,
            'address_id' => $this->paddle->createAddress($customer->paddle_id, $country)['id'],
            'items' => $items,
            'collection_mode' => 'manual',
            'status' => 'billed',
            'currency_code' => 'USD',
            'billing_details' => [
                'enable_checkout' => true,
                'payment_terms' => ['interval' => 'day', 'frequency' => (int) $data['due_days']],
            ],
            'custom_data' => $custom,
        ]);

        // The payer for this container is now the client's account (the mapper accepts it).
        $container?->forceFill(['billing_account_id' => $account->id])->save();

        $checkoutUrl = $txn['checkout']['url'] ?? null;
        Transaction::updateOrCreate(['paddle_id' => $txn['id']], [
            'billable_type' => $account->getMorphClass(),
            'billable_id' => $account->id,
            'invoice_number' => $txn['invoice_number'] ?? null,
            'status' => $txn['status'] ?? 'billed',
            'total' => $txn['details']['totals']['grand_total'] ?? $txn['details']['totals']['total'] ?? '0',
            'tax' => $txn['details']['totals']['tax'] ?? '0',
            'currency' => $txn['currency_code'] ?? 'USD',
            'billed_at' => ! empty($txn['billed_at']) ? Carbon::parse($txn['billed_at'], 'UTC') : now(),
            'workspace_id' => $workspace->id,
            'container_id' => $container?->id,
            'kind' => $data['kind'],
            'checkout_url' => $checkoutUrl,
        ]);

        AdminAudit::record('invoice.created', $container ?? $workspace, $workspace, [
            'kind' => $data['kind'], 'transaction' => $txn['id'], 'billing_email' => $account->email, 'due_days' => (int) $data['due_days'],
        ]);

        return ['transaction_id' => $txn['id'], 'checkout_url' => $checkoutUrl];
    }
}
