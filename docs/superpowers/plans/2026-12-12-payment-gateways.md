# Payment Gateways Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let customers pay with Paddle, Stripe, bKash, SSLCommerz or EPS, each switched on or off by the platform admin, with taka gateways billed by a monthly or yearly invoice.

**Architecture:** Paddle stays on Cashier's tables, untouched. Every other gateway goes through one local model:
- `gateway_subscriptions` (one per container while billed);
- `gateway_invoices` (one per billing period);
- `gateway_payment_attempts` (one per redirect to a gateway).

Each gateway is a driver class behind `PaymentGateway`; the three taka gateways also implement `RedirectGateway`. `LocalBilling` owns the lifecycle and `payments:renew` runs the taka renewals. Stripe runs real subscriptions and reports through signed webhooks. Plan changes on containers go through a shared `ContainerPlans` service, extracted from `SubscriptionMapper`.

**Tech Stack:**
- API: Laravel 13, PHP 8.5, MariaDB; PHPUnit with `Http::fake()`.
- Web: Nuxt 4, Tailwind 4, lucide-vue-next.

**Spec:** `docs/superpowers/specs/2026-12-12-payment-gateways-design.md`

## Global Constraints

**Keys and secrets**
- Keys stay in `api/.env` only, read through `config/payments.php`.
- Secrets never reach the browser, the database (including attempt `response` JSON), logs or audit properties.

**Gateways and switches**
- Gateway keys: `paddle`, `stripe`, `bkash`, `sslcommerz`, `eps`. Labels: Paddle, Stripe, bKash, SSLCommerz, EPS.
- Currencies: Paddle and Stripe charge USD; bKash, SSLCommerz and EPS charge BDT.
- Switch settings are `payments.<key>.enabled`. Paddle defaults to true, the rest to false.
- A switch cannot turn on while keys are missing (422).
- Turning a switch off only blocks new payments with that gateway.

**Money and payments**
- Amounts are stored in minor units: cents and poisha. BDT plan prices live in `plans.price_bdt_month` and `plans.price_bdt_year` (poisha, nullable).
- A payment counts only after a server-to-server check. The verified amount must equal the invoice amount and the currency must match. Browser return parameters alone never mark anything paid.

**Taka renewals**
- Invoices are issued 7 days before the period ends (`config('payments.invoice_days_before')`, default 7).
- Grace is 7 days (`config('payments.grace_days')`, default 7). After grace the container goes to `Plan::default()`.
- Taka plan changes apply at the next renewal. Stripe plan changes apply at once with proration.

**Dependencies and process**
- No new Composer packages: use Laravel's HTTP client only.
- Don't touch the uncommitted console-redesign changes in the working tree. Commit by explicit path; when a file also carries redesign edits, stage only this plan's hunks.
- PHP: `C:/xampp/php/php.exe`. Tests: `cd api && C:/xampp/php/php.exe artisan test --filter=<Name>`. Lint: `vendor/bin/pint --dirty`. Web type check: `cd web && npx vue-tsc --noEmit`.

## Review Focus

1. **Duplicate return.** The browser return and the SSLCommerz IPN (or a reload of the return URL) arrive for the same attempt. Exactly one payment and one period extension should happen. Covered by `test_verifying_the_same_attempt_twice_extends_once` (Task 5).
2. **Underpayment.** The gateway reports a paid status with a smaller amount or another currency. The invoice must stay open, and the attempt is marked `failed` with reason `amount_mismatch`. Covered by `test_amount_mismatch_is_not_paid` (Task 5).
3. **Gateway switched off.** A gateway is switched off after an invoice was issued. Paying with it returns 422, and paying with another enabled taka gateway works. Covered by `test_paying_with_a_disabled_gateway_is_refused` (Task 8).
4. **Payment after the end.**
   - An invoice is paid after its subscription ended in grace, or after the container was deleted.
   - No plan change should happen. The attempt is recorded as paid, the invoice gets status `paid_late`, and a `payment.orphaned` platform event fires so the admin can refund.
   - Covered by `test_payment_for_an_ended_subscription_is_flagged_not_applied` (Task 5).
5. **Forged Stripe webhook.** A Stripe webhook arrives with a bad or old signature, or replays an event already handled. Expect 400 for a bad signature or one more than 300 s old; a replayed event id does nothing. Covered by `test_rejects_bad_or_stale_signatures` and `test_replayed_event_is_ignored` (Task 7).

---

### Task 1: Schema, models, config, registry, ContainerPlans

**Files:**
- Create: `api/database/migrations/2026_12_12_210000_create_gateway_billing_tables.php`, `api/app/Models/GatewaySubscription.php`, `api/app/Models/GatewayInvoice.php`, `api/app/Models/GatewayPaymentAttempt.php`, `api/config/payments.php`, `api/app/Services/Payments/PaymentGateway.php`, `api/app/Services/Payments/RedirectGateway.php`, `api/app/Services/Payments/VerifiedPayment.php`, `api/app/Services/Payments/Payer.php`, `api/app/Services/Payments/GatewayRegistry.php`, `api/app/Services/Payments/GatewayException.php`, `api/app/Services/Billing/ContainerPlans.php`
- Modify: `api/app/Support/SettingsRegistry.php`, `api/app/Http/Controllers/Admin/SettingsAdminController.php` (hide and refuse `managed` keys), `api/app/Services/Billing/SubscriptionMapper.php` (use `ContainerPlans`), `api/app/Models/Container.php`, `api/app/Models/Plan.php`, `api/.env.example`
- Test: `api/tests/Feature/Payments/GatewayRegistryTest.php`

**Interfaces:**
- Produces:
  - **Migration.**
    - `gateway_subscriptions`: id, container_id (FK, cascade), workspace_id (FK), plan_id (FK), interval (`month|year`), gateway (string 16), currency (char 3), amount_minor (uint), status (`pending|active|past_due|canceled|ended`, string 12), current_period_start / current_period_end (timestamp, null), cancel_at_period_end (bool, default false), scheduled_plan_id (FK nullable), scheduled_interval (nullable), external_id (nullable, index; Stripe sub id), external_customer_id (nullable), external_item_id (nullable), grace_ends_at (timestamp null), ended_at (timestamp null), timestamps. Index on (container_id, status).
    - `gateway_invoices`: id, number (string unique, `TRK-` + 6-digit id), gateway_subscription_id (FK nullable, null on delete), workspace_id (FK), container_id (FK nullable, null on delete), plan_id (FK), interval, currency, amount_minor, status (`open|paid|void|paid_late`), period_start, period_end, due_at, paid_at (null), paid_gateway (null), reference (null), pay_token (string 40 unique), timestamps.
    - `gateway_payment_attempts`: id, gateway_invoice_id (FK cascade), gateway, tran_id (string 40 unique), status (`started|paid|failed|canceled`), external_id (null), reference (null), failure_reason (string null), response (json null), timestamps.
    - `plans`: price_bdt_month and price_bdt_year (uint null).
    - `workspaces`: billing_phone (string 20 null).
  - **Models.** Use `#[Fillable]` per project style, with casts for dates, bools and JSON.
    - Relations: `GatewaySubscription::container()`, `plan()`, `scheduledPlan()`, `invoices()`; `GatewayInvoice::subscription()`, `attempts()`, `container()`, `workspace()`, `plan()`; `GatewayPaymentAttempt::invoice()`.
    - `GatewaySubscription::isLive(): bool` (active or past_due).
    - `GatewayInvoice::booted()` sets `pay_token = Str::random(40)` on create and `number` after create.
  - `Container::gatewaySubscription(): ?GatewaySubscription`: the latest whose status is active or past_due.
  - `Container::gatewaySubscriptions(): HasMany`.
  - `Plan::bdtPrice(string $interval): ?int`.
  - **`config/payments.php`:**
    - `invoice_days_before` (env `PAYMENTS_INVOICE_DAYS_BEFORE`, 7) and `grace_days` (`PAYMENTS_GRACE_DAYS`, 7).
    - `gateways.stripe`: `secret_key` (`STRIPE_SECRET_KEY`), `webhook_secret` (`STRIPE_WEBHOOK_SECRET`).
    - `gateways.bkash`: `sandbox` (`BKASH_SANDBOX`, true), `app_key`, `app_secret`, `username`, `password` (`BKASH_APP_KEY`, `BKASH_APP_SECRET`, `BKASH_USERNAME`, `BKASH_PASSWORD`).
    - `gateways.sslcommerz`: `sandbox` (`SSLCOMMERZ_SANDBOX`, true), `store_id`, `store_password` (`SSLCOMMERZ_STORE_ID`, `SSLCOMMERZ_STORE_PASSWORD`).
    - `gateways.eps`: `sandbox` (`EPS_SANDBOX`, true), `username`, `password`, `hash_key`, `merchant_id`, `store_id` (`EPS_USERNAME`, `EPS_PASSWORD`, `EPS_HASH_KEY`, `EPS_MERCHANT_ID`, `EPS_STORE_ID`).
    - Paddle stays in `config/cashier.php`.
  - **`PaymentGateway`.** `key(): string`, `label(): string`, `currency(): string`, `renews(): 'auto'|'invoice'`, `missingKeys(): list<string>` (env names), `sandbox(): bool`, `testConnection(): array{ok: bool, message: string}`.
  - **`RedirectGateway extends PaymentGateway`:**
    - `start(GatewayPaymentAttempt $attempt, Payer $payer, string $returnUrl): string` returns the URL to redirect to, and stores `external_id` on the attempt.
    - `verify(GatewayPaymentAttempt $attempt, array $params): VerifiedPayment`.
  - `final readonly class VerifiedPayment(string $status /* paid|failed|canceled|pending */, ?int $amountMinor, ?string $currency, ?string $reference, array $raw, ?string $reason = null)`.
  - `final readonly class Payer(string $name, string $email, ?string $phone, string $country)`.
  - **`GatewayRegistry`** (singleton):
    - `all(): array<string, PaymentGateway>`, in the fixed order `paddle, stripe, bkash, sslcommerz, eps`;
    - `get(string $key): PaymentGateway` (throws `GatewayException`);
    - `configured(string $key): bool`;
    - `enabled(string $key): bool`: the setting is on and the gateway is configured;
    - `enabledFor(string $currency): list<string>`.
    - The driver classes come from Tasks 2–4 and 7. `PaddleGateway` is a thin class created in this task: currency USD, renews auto, missingKeys from `cashier.seller_id`, `cashier.api_key`, `cashier.webhook_secret` (env names `PADDLE_SELLER_ID`, `PADDLE_API_KEY`, `PADDLE_WEBHOOK_SECRET`), and `testConnection()` calls `PaddleClient` GET `/event-types`.
    - Until Tasks 2–4 and 7 land, the registry binds only `paddle`. Each driver task adds its line to `GatewayRegistry::DRIVERS`.
  - **Settings.** Five `payments.<key>.enabled` bool definitions with `'managed' => true`. `SettingsAdminController::index` omits managed keys and `update` rejects them with 422.
  - **`ContainerPlans::assign(Container $c, Plan $plan, array $extra = []): void`.** Moved from `SubscriptionMapper::setPlan`: force-fills plan_id plus extra, and runs the `SubscriptionMapper::$planChanged` hooks when the plan changed. `SubscriptionMapper` calls it.

- [ ] **Step 1: Write the failing tests** in `GatewayRegistryTest`:
  - `test_lists_gateways_in_order_with_currency`: keys equal `['paddle']` plus the drivers bound so far, Paddle's currency is `USD`.
  - `test_unconfigured_gateway_is_never_enabled`: set `payments.paddle.enabled` true and empty the cashier keys, then `enabled('paddle')` is false and `missingKeys()` contains `PADDLE_API_KEY`.
  - `test_managed_settings_are_hidden_and_refused`: admin `GET /api/v1/admin/settings` has no `payments.paddle.enabled` key, and `PATCH` with it returns 422.
  - `test_container_plans_assign_runs_hooks_once`: register a counting hook in `SubscriptionMapper::$planChanged`, then assign the same plan twice; the count is 1.
- [ ] **Step 2: Run** `artisan test --filter=GatewayRegistryTest`. Expected: FAIL, class not found.
- [ ] **Step 3: Implement** the migration, models, config, interfaces, registry, `PaddleGateway`, settings and `ContainerPlans`. Add the env names to `.env.example` with empty values and comments.
- [ ] **Step 4: Run** `--filter=GatewayRegistryTest`, then the full suite. Expected: all green (the existing 290 still pass).
- [ ] **Step 5: Commit** `payments: gateway tables, registry and switches`.

### Task 2: bKash driver

**Files:** Create `api/app/Services/Payments/Gateways/BkashGateway.php`; Modify `GatewayRegistry::DRIVERS`; Test `api/tests/Feature/Payments/BkashGatewayTest.php`

**Interfaces:**
- Consumes: `RedirectGateway`, `VerifiedPayment`, `Payer`, `GatewayPaymentAttempt` (Task 1).
- Produces: `BkashGateway implements RedirectGateway`, key `bkash`, BDT, renews `invoice`.
- **Base URL:** sandbox `https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout`; live `https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout`.
- **Token:** POST `/token/grant` with headers `username` and `password` and JSON `{app_key, app_secret}`. Read `id_token` and cache it for 50 minutes in Laravel cache under `payments:bkash:token`.
- **`start`:**
  - POST `/create` with headers `Authorization: <id_token>` and `X-APP-Key`, and JSON `{mode: "0011", payerReference: <payer phone or invoice number>, callbackURL: $returnUrl, amount: "<major with 2 decimals>", currency: "BDT", intent: "sale", merchantInvoiceNumber: <attempt tran_id>}`.
  - Store `paymentID` as `external_id` and return `bkashURL`.
  - A non-`0000` statusCode throws `GatewayException` with bKash's `statusMessage`.
- **`verify($attempt, $params)`:**
  - `$params['status'] !== 'success'` gives canceled or failed, with no API call.
  - Otherwise POST `/execute {paymentID}`. `transactionStatus === "Completed"` gives paid, with amount from `amount`, reference `trxID`, currency `BDT`.
  - If execute errors with code `2062` (already executed), POST `/payment/status {paymentID}` and use that.
- **`testConnection`:** the grant succeeds → ok, "Token granted".

- [ ] **Step 1: Write failing tests** with `Http::fake` keyed by URL:
  - `test_start_returns_bkash_url_and_stores_payment_id`: asserts the create request carried amount `"500.00"`, currency BDT, merchantInvoiceNumber = tran_id, and that `external_id` = `TR001`.
  - `test_verify_success_executes_and_returns_paid`: verify with `['paymentID' => 'TR001', 'status' => 'success']`. Expect `status === 'paid'`, `amountMinor === 50000`, `reference === 'TRX9'`.
  - `test_verify_cancel_makes_no_call`: `Http::assertNothingSent()` after the grant.
  - `test_already_executed_falls_back_to_status_query`.
  - `test_token_is_cached`: two starts make one grant request.
- [ ] **Step 2: Run** `--filter=BkashGatewayTest`. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `payments: bKash tokenized checkout driver`.

### Task 3: SSLCommerz driver

**Files:** Create `api/app/Services/Payments/Gateways/SslcommerzGateway.php`; Modify `GatewayRegistry::DRIVERS`; Test `api/tests/Feature/Payments/SslcommerzGatewayTest.php`

**Interfaces:**
- Produces: `SslcommerzGateway implements RedirectGateway`, key `sslcommerz`, BDT.
- **Hosts:** sandbox `https://sandbox.sslcommerz.com`; live `https://securepay.sslcommerz.com`.
- **`start`:**
  - POST form to `/gwprocess/v4/api.php` with:
    - `store_id`, `store_passwd`, `total_amount` (major, 2 decimals), `currency=BDT`, `tran_id`;
    - `success_url`, `fail_url` and `cancel_url`, all set to `$returnUrl`;
    - `ipn_url = route('payments.ipn', 'sslcommerz')`;
    - payer fields `cus_name`, `cus_email`, `cus_phone`, `cus_add1=N/A`, `cus_city=N/A`, `cus_country`;
    - `shipping_method=NO`, `product_name="Trackr <plan> plan"`, `product_category=SaaS`, `product_profile=non-physical-goods`.
  - `status === 'SUCCESS'` → store `sessionkey` as `external_id` and return `GatewayPageURL`. Otherwise throw `GatewayException(failedreason)`.
- **`verify`:**
  - Requires `$params['val_id']`. Without it the result is failed, or canceled when `$params['status'] === 'CANCELLED'`.
  - GET `/validator/api/validationserverAPI.php?val_id=&store_id=&store_passwd=&format=json`.
  - `status` in `VALID` or `VALIDATED` and `tran_id` equal to the attempt's gives paid: amount from `amount`, currency `currency_type`, reference `bank_tran_id`.
  - A different `tran_id` gives failed with reason `tran_id_mismatch`.
  - Strip nothing secret, because the response holds no secret.
- **`testConnection`:** POST the init API with a 10 BDT dummy `tran_id` `TEST<time>`. `SUCCESS` → ok.

- [ ] **Step 1: Write failing tests:**
  - `test_start_posts_required_fields_and_returns_gateway_url`;
  - `test_verify_valid_returns_paid_with_bank_reference`;
  - `test_verify_rejects_other_tran_id`;
  - `test_verify_without_val_id_is_failed_and_calls_nothing`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `payments: SSLCommerz driver`.

### Task 4: EPS driver

**Files:** Create `api/app/Services/Payments/Gateways/EpsGateway.php`; Modify `GatewayRegistry::DRIVERS`; Test `api/tests/Feature/Payments/EpsGatewayTest.php`

**Interfaces:**
- Produces: `EpsGateway implements RedirectGateway`, key `eps`, BDT.
- **Hosts:** sandbox `https://sandboxpgapi.eps.com.bd`; live `https://pgapi.eps.com.bd`.
- **Hash:** `x-hash = base64_encode(hash_hmac('sha512', $data, $hashKey, true))`, from EPS's official `EPS_Laravel` sample.
- **Token:** POST `/v1/Auth/GetToken {userName, password}` with `x-hash` of the username. Read `token` and cache it for 50 minutes under `payments:eps:token`.
- **`start`:**
  - POST `/v1/EPSEngine/InitializeEPS` with `x-hash` of the tran_id, `Authorization: Bearer <token>`, and JSON:
    - `{merchantId, storeId, CustomerOrderId: invoice number, merchantTransactionId: tran_id, transactionTypeId: 1, totalAmount: <major float>}`;
    - `successUrl`, `failUrl` and `cancelUrl`, all `$returnUrl`;
    - `customerName`, `customerEmail`, `customerAddress: "N/A"`, `customerCity: "Dhaka"`, `customerState: "Dhaka"`, `customerPostcode: "1000"`, `customerCountry: "BD"`, `customerPhone`;
    - `productName: "Trackr <plan> plan"`, `productProfile: "general"`, `productCategory: "SaaS"`.
  - Return `RedirectURL` and store `TransactionId` as `external_id`. A missing `RedirectURL` throws `GatewayException(ErrorMessage)`.
- **`verify`:**
  - Always GET `/v1/EPSEngine/CheckMerchantTransactionStatus?merchantTransactionId=<tran_id>` with `x-hash` of the tran_id and the bearer token.
  - Read the status, case-insensitive, from `Status`, `status` or `transactionStatus`. `SUCCESS` gives paid, with amount from `TotalAmount` or `totalAmount` and reference `EpsTransactionId`, `EPSTransactionId` or `TransactionId`.
  - `CANCEL…` gives canceled; anything else gives failed.
  - Browser params are ignored apart from logging.
- **`testConnection`:** the token succeeds → ok.

- [ ] **Step 1: Write failing tests:**
  - `test_hash_matches_eps_reference`: `EpsGateway::hash('abc', 'key')` equals `base64_encode(hash_hmac('sha512','abc','key',true))`.
  - `test_start_sends_hashed_request_and_returns_redirect`: asserts the `x-hash` header equals `hash(tran_id)`.
  - `test_verify_uses_status_api_not_browser_params`: browser says `Status=Success`, the API says `Failed`, so the result is failed.
  - `test_verify_success_returns_paid`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `payments: EPS driver`.

### Task 5: LocalBilling core: checkout, pay, verify, activate

**Files:**
- Create: `api/app/Services/Payments/LocalBilling.php`, `api/app/Http/Controllers/Billing/PaymentReturnController.php`, `api/app/Notifications/PaymentReceived.php`
- Modify: `api/routes/api.php`, next to the Paddle webhook route and outside auth:
  - `Route::match(['get','post'], 'payments/return/{tranId}', ...)->name('payments.return')`;
  - `Route::post('payments/ipn/{gateway}', ...)->name('payments.ipn')`;
  - both throttled 60/min.
- Test: `api/tests/Feature/Payments/LocalBillingTest.php`

**Interfaces:**
- Consumes: Tasks 1–4.
- Produces (`LocalBilling`):
  - `checkoutTaka(Container $c, Plan $plan, string $interval, string $gateway, Payer $payer): string` (redirect URL).
    - Throws `GatewayException` when the gateway is not an enabled BDT gateway, and a 422 `ValidationException` when the plan has no BDT price for that interval.
    - Voids any `pending` subscription of the container and its open invoices.
    - Creates the subscription (pending; amount = BDT price; currency BDT), the first invoice (open; period now → now + interval; due now) and an attempt, then calls `start`.
  - `payInvoice(GatewayInvoice $inv, string $gateway, Payer $payer): string`. Invoice must be `open` (else 409). Creates a new attempt and returns the redirect URL.
  - `complete(GatewayPaymentAttempt $a, array $params): GatewayPaymentAttempt`:
    - Runs in `DB::transaction` with `lockForUpdate` on the attempt. An attempt already `paid` returns at once.
    - Calls `verify`.
    - When paid: checks amount and currency against the invoice (a mismatch gives the attempt `failed` with reason `amount_mismatch`), marks the attempt paid, marks the invoice paid (`paid_at`, `paid_gateway`, `reference`), then calls `applyPaidInvoice`.
    - Otherwise marks the attempt failed or canceled.
  - `applyPaidInvoice(GatewayInvoice $inv): void`:
    - **Subscription pending** → active. Period = invoice period. `ContainerPlans::assign` with `['billing_state' => null, 'comped_plan_id' => null, 'comped_until' => null]`.
    - **Subscription active or past_due** → period_end = invoice period_end, status active, grace_ends_at null, container `billing_state` null.
    - **Subscription ended or canceled, or container gone** → invoice status `paid_late`, plus `PlatformEvents::fire('payment.orphaned', [...])`.
    - Notifies the workspace owner with `PaymentReceived`.
  - `returnUrl(GatewayPaymentAttempt $a): string`, i.e. `route('payments.return', $a->tran_id)`.
- **`PaymentReturnController`:**
  - `return($tranId)`: finds the attempt (404 if missing), calls `complete`, then redirects to `{frontend}/app/containers/{id}?payment=<paid|failed|canceled>`, or to `/app/billing?payment=…` when the container is gone.
  - `ipn($gateway)` (SSLCommerz only): looks up by `tran_id` and calls `complete`. Returns 200 `{ok:true}`.

- [ ] **Step 1: Write failing tests,** using `Http::fake` for bKash from Task 2's fixtures:
  - `test_taka_checkout_then_return_activates_plan`: pro month BDT 250000, return with `status=success`. Container plan is pro, subscription active, invoice paid, period_end ≈ now+1 month.
  - `test_amount_mismatch_is_not_paid`: execute returns `amount "100.00"`. Invoice stays open, attempt failed `amount_mismatch`, container still free.
  - `test_verifying_the_same_attempt_twice_extends_once`: call return twice. One `PaymentReceived` and an unchanged period_end.
  - `test_canceled_return_leaves_subscription_pending`.
  - `test_payment_for_an_ended_subscription_is_flagged_not_applied`: invoice status `paid_late`, `payment.orphaned` fired, plan unchanged.
  - `test_plan_without_bdt_price_cannot_checkout_in_taka`: 422.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS. Then the full suite.
- [ ] **Step 5: Commit** `payments: taka checkout, verification and activation`.

### Task 6: Taka renewals: `payments:renew`

**Files:** Create `api/app/Console/Commands/RenewGatewaySubscriptions.php`, `api/app/Notifications/InvoiceIssued.php`, `api/app/Notifications/InvoiceOverdue.php`; Modify `api/routes/console.php` (hourly, withoutOverlapping), `LocalBilling`; Test `api/tests/Feature/Payments/RenewalsTest.php`

**Interfaces:**
- Produces:
  - `LocalBilling::issueRenewal(GatewaySubscription $s): ?GatewayInvoice`:
    - Skips when `cancel_at_period_end` is set or an invoice for the next period already exists.
    - Applies `scheduled_plan_id` and `scheduled_interval`, then clears them.
    - Amount = the plan's BDT price; if that price is now null, ends at period end instead.
    - Period = old end → +interval; due_at = old end.
    - Notifies `InvoiceIssued`, linking to `{frontend}/app/billing?invoice=<id>`.
  - `LocalBilling::scheduleChange(GatewaySubscription $s, Plan $plan, string $interval): void`.
  - `LocalBilling::cancelAtPeriodEnd(GatewaySubscription $s, bool $cancel): void`.
- **Command** (`payments:renew`), in order:
  - **(a)** Pending subscriptions older than 24 h → canceled, with their open invoices voided.
  - **(b)** Active taka subscriptions whose period ends within `invoice_days_before` days → `issueRenewal`.
  - **(c)** Active subscriptions past period_end:
    - if `cancel_at_period_end` is set → `end()` (status canceled, plan back to default, open invoices voided);
    - else → past_due, `grace_ends_at = period_end + grace_days`, container `billing_state=past_due`, notify `InvoiceOverdue`.
  - **(d)** Past-due subscriptions past `grace_ends_at` → `end()`, status ended.
  - Stripe subscriptions are skipped (`renews()==='auto'`).

- [ ] **Step 1: Write failing tests:**
  - `test_issues_invoice_seven_days_before_end_once`;
  - `test_scheduled_change_applies_to_next_invoice`;
  - `test_unpaid_at_end_goes_past_due_then_free_after_grace`: travel to end+1 day, then past_due; to end+8 days, then plan free and status ended.
  - `test_paying_in_grace_continues_from_old_end`;
  - `test_cancel_at_period_end_ends_without_invoice`;
  - `test_stale_pending_is_cleaned_up`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `payments: taka renewals, grace and reminders`.

### Task 7: Stripe: subscriptions and webhooks

**Files:**
- Create: `api/app/Services/Payments/Gateways/StripeGateway.php`, `api/app/Http/Controllers/Billing/StripeWebhookController.php`
- Modify: `GatewayRegistry::DRIVERS`, `api/routes/api.php` (`POST billing/stripe/webhook`, outside auth), `LocalBilling`
- Test: `api/tests/Feature/Payments/StripeTest.php`

**Interfaces:**
- Produces `StripeGateway implements PaymentGateway` (USD, renews `auto`). The base URL is `https://api.stripe.com/v1`, with form-encoded requests, Bearer secret key and header `Stripe-Version: 2024-06-20`.
- **Gateway methods:**
  - `checkout(GatewaySubscription $s, string $email, string $successUrl, string $cancelUrl): string`. POST `/checkout/sessions` with `mode=subscription`, `customer_email`, line item `price_data` (usd, unit_amount = amount_minor, `recurring[interval]`, `product_data[name]="Trackr <plan>"`), `metadata[gateway_subscription_id]` and `subscription_data[metadata][gateway_subscription_id]`. Returns `url`.
  - `retrieve(string $subId): array`.
  - `changePrice(GatewaySubscription $s, Plan $plan, string $interval, int $amount): array`: POST `/subscriptions/{id}` with `items[0][id]`, `items[0][price_data]…` and `proration_behavior=create_prorations`.
  - `setCancelAtPeriodEnd(string $id, bool $v): array`.
  - `cancelNow(string $id): void` (DELETE).
  - `portalUrl(string $customerId, string $returnUrl): string`.
  - `static verifySignature(string $payload, ?string $header, string $secret, int $tolerance = 300): bool`: header `t=…,v1=…`, HMAC-SHA256 of `"{t}.{payload}"`, constant-time compare.
  - `testConnection` = GET `/balance` ok.
- **`LocalBilling` methods:**
  - `checkoutStripe(Container, Plan, interval, email): string`: pending subscription in USD at the active `PlanPrice` amount.
  - `applyStripeEvent(array $event): void`:
    - `checkout.session.completed` → store external_id, external_customer_id, external_item_id (from `retrieve`), status active, periods, `ContainerPlans::assign`;
    - `invoice.paid` → refresh the period, status active, `billing_state` null, create a paid `GatewayInvoice` (reference = Stripe invoice id, paid_gateway stripe), notify `PaymentReceived`;
    - `invoice.payment_failed` → past_due, plus a `PaymentFailed` notification;
    - `customer.subscription.updated` → sync cancel_at_period_end and the period;
    - `customer.subscription.deleted` → end, plan back to default.
  - Processed event ids are stored in the existing `webhook_events` table with source `stripe`; a duplicate is ignored.
- **`StripeWebhookController`:** 400 if the secret is unset or the signature fails; otherwise apply the event and return 200.

- [ ] **Step 1: Write failing tests:**
  - `test_checkout_creates_subscription_mode_session`;
  - `test_rejects_bad_or_stale_signatures`;
  - `test_session_completed_activates_container`;
  - `test_invoice_paid_extends_and_records_invoice`;
  - `test_payment_failed_marks_past_due`;
  - `test_subscription_deleted_returns_to_free`;
  - `test_replayed_event_is_ignored`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `payments: Stripe subscriptions and webhooks`.

### Task 8: Customer billing API across gateways

**Files:**
- Modify: `api/app/Http/Controllers/Api/BillingController.php`, `api/app/Http/Controllers/Api/InvoiceController.php`, `api/routes/api.php`, `api/app/Services/Billing/SubscriptionManager.php` (`stopBillingForDeletion`), `api/app/Http/Resources/PlanResource.php`
- Test: `api/tests/Feature/Payments/CustomerBillingTest.php`

**Interfaces:**
- **`state()` gains three keys:**
  - `gateways`: list of `{key,label,currency,renews}` from `enabledFor('USD')` + `enabledFor('BDT')`;
  - `gateway`: `'paddle'`, the local subscription's gateway, or null;
  - `local`: null or `{status, gateway, currency, amount_minor, interval, period_end, cancel_at_period_end, grace_ends_at, scheduled: {plan, interval}|null, open_invoice: {id, number, amount_minor, currency, due_at}|null}`.
- `available[].prices` gains `bdt: {month: ?int, year: ?int}` (poisha).
- **`POST containers/{c}/billing/checkout`** accepts `gateway` (default `paddle`, `Rule::in(registry keys)`) and `phone` (required for bkash, sslcommerz and eps when the workspace has no `billing_phone`; regex `/^\+?[0-9]{10,15}$/`; saved on the workspace).
  - A disabled gateway gives 422 `gateway`.
  - Paddle returns the existing payload. Others return `{redirect_url}`.
  - A container with a live Paddle or gateway subscription gives 409 `already_subscribed`.
- **change / cancel / resume / payment-method** dispatch on whichever live subscription exists:
  - taka change → `scheduleChange` (or cancel at period end for `free`);
  - Stripe change → `changePrice`;
  - Stripe payment-method → `portalUrl`;
  - taka payment-method → 409.
- **Invoices:**
  - `GET workspaces/{w}/gateway-invoices` returns `{data: [{id, number, container: {id,name}|null, plan, interval, amount_minor, currency, status, period_start, period_end, due_at, paid_at, paid_gateway}]}`, newest first, for members with billing rights.
  - `POST gateway-invoices/{invoice}/pay {gateway, phone?}` returns `{redirect_url}`. It checks the policy that the user manages billing in that workspace.
- **Deletion:** `stopBillingForDeletion` also cancels Stripe now, or ends a taka subscription and voids its open invoices.

- [ ] **Step 1: Write failing tests:**
  - `test_state_lists_only_enabled_gateways`;
  - `test_checkout_with_bkash_returns_redirect_and_saves_phone`;
  - `test_paying_with_a_disabled_gateway_is_refused`;
  - `test_cannot_checkout_twice`;
  - `test_taka_change_is_scheduled_for_renewal`;
  - `test_invoice_list_and_pay_requires_billing_role`: a developer gets 403;
  - `test_deleting_container_ends_taka_billing`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS. Then the full suite.
- [ ] **Step 5: Commit** `billing: choose a gateway at checkout; local invoices`.

### Task 9: Admin API: gateways, BDT prices, local billing lists

**Files:**
- Create: `api/app/Http/Controllers/Admin/PaymentGatewayAdminController.php`, `api/app/Http/Controllers/Admin/GatewayBillingAdminController.php`
- Modify: `api/routes/admin.php`, `api/app/Http/Controllers/Admin/PlanAdminController.php` (rules gain `price_bdt_month` and `price_bdt_year`, nullable integer 0–100000000; the Free plan can't have them), the plan admin resource (expose both)
- Test: `api/tests/Feature/Admin/PaymentGatewaysAdminTest.php`

**Interfaces:**
- **`GET admin/payment-gateways`** returns `{data: [{key, label, currency, renews, sandbox, configured, missing: [env names], enabled, live_subscriptions: int}]}`.
- **`PATCH admin/payment-gateways/{key} {enabled: bool}`:**
  - 422 if enabling a gateway that isn't configured;
  - writes the setting;
  - `AdminAudit::record('payment_gateway.enabled'|'payment_gateway.disabled', null, null, ['gateway' => key])`;
  - returns the row.
- **`POST admin/payment-gateways/{key}/test`** returns `{ok, message}`. Throttle 6/min. Exceptions become `{ok:false, message}` with any secret values scrubbed.
- **`GET admin/gateway-subscriptions?gateway=&status=`** and **`GET admin/gateway-invoices?gateway=&status=`** are paginated 25 per page, with workspace and container names.

- [ ] **Step 1: Write failing tests:**
  - `test_lists_gateways_with_missing_keys_and_no_secrets`: the response JSON contains no configured secret value.
  - `test_cannot_enable_unconfigured_gateway`;
  - `test_toggle_is_audited`;
  - `test_test_connection_reports_failure_without_secrets`;
  - `test_plan_bdt_prices_save_and_free_plan_refuses`;
  - `test_lists_local_invoices`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Commit** `admin: payment gateway switches and local billing lists`.

### Task 10: Admin web: Payment gateways page, BDT prices, local billing tabs

**Files:**
- Create: `web/app/pages/admin/payment-gateways.vue`
- Modify:
  - `web/app/layouts/admin.vue` (Billing group: add `{ to: '/admin/payment-gateways', label: 'Payment gateways' }`; stage only this hunk);
  - `web/app/pages/admin/plans/[id].vue` (two BDT inputs in taka, saved as poisha);
  - `web/app/pages/admin/subscriptions.vue` and `web/app/pages/admin/invoices.vue` (a "Paddle | Other gateways" segmented tab; the other tab lists the Task 9 endpoints);
  - `web/app/utils/types.ts` (`PaymentGatewayRow`, `GatewayInvoice`, `GatewaySubscriptionRow`).

**Page layout.** One card per gateway, in the console style:
- gateway name and currency badge;
- "Renews automatically" or "Invoice each period";
- a Sandbox/Live badge;
- keys: "All keys set", or the missing env names in mono;
- the count of live subscriptions;
- a "Test connection" button showing the result inline;
- a switch, disabled with a tooltip "Add the keys in api/.env first" when not configured.

Toggling shows a toast. Turning off a gateway with live subscriptions asks for confirmation: "Existing subscriptions keep running; new payments with <label> stop."

- [ ] **Step 1:** Implement the page and edits.
- [ ] **Step 2:** `npx vue-tsc --noEmit`. Expected: exit 0.
- [ ] **Step 3:** Check in the browser: the page loads; with no keys every non-Paddle switch is disabled; a test shows its message.
- [ ] **Step 4:** Commit `web: admin payment gateways page and taka prices`.

### Task 11: Customer web: pick a gateway, pay invoices

**Files:**
- Modify:
  - `web/app/components/app/AppPlanPanel.vue`: the checkout modal gets a gateway picker of radio cards from `state.gateways` (label, currency, "Renews automatically"/"Invoice each month or year"), shows the BDT amount for taka gateways, and asks for a phone number when needed. For non-Paddle results it sets `window.location.href = redirect_url`. It shows `local` state: gateway, next invoice, "Pay now" for an open invoice, and the grace notice.
  - `web/app/pages/app/billing.vue`: a "Payments" table from `gateway-invoices` with a Pay button for open invoices (the gateway picker in a modal). With `?invoice=<id>` it opens the pay modal for that invoice.
  - `web/app/pages/app/containers/[id].vue`: a `?payment=paid|failed|canceled` toast, then the query is removed.
  - `web/app/utils/types.ts`.

- [ ] **Step 1:** Implement.
- [ ] **Step 2:** `npx vue-tsc --noEmit`. Expected: exit 0.
- [ ] **Step 3:** In the browser, with `payments.bkash.enabled` forced on through tinker and fake keys, the picker lists bKash and checkout returns a gateway error toast (sandbox is unreachable without real keys). Then turn it off again.
- [ ] **Step 4:** Commit `web: gateway picker and taka invoices for customers`.

### Task 12: Docs

**Files:** Modify `README.md` (a Payment gateways section: env names per gateway, sandbox flags, callback and IPN URLs, the Stripe webhook URL and events to subscribe to, and how renewals work); `docs/superpowers/specs/2026-12-12-payment-gateways-design.md` (Results: what was verified, and that real sandbox runs await the user's keys).

- [ ] **Step 1:** Write.
- [ ] **Step 2:** Full suite, Pint, vue-tsc. Expected: all green.
- [ ] **Step 3:** Commit `docs: payment gateways`.
