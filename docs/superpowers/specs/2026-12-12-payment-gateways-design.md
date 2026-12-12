# Payment gateways: design

_Approved 12 Dec 2026. Branch `payment-gateways`._

## Intent

Customers in Bangladesh should be able to pay in taka with bKash, SSLCommerz or EPS instead of only by card in dollars through Paddle. Stripe is offered as a second card gateway. The platform admin turns each gateway on or off.

## Decided with the user

- Five gateways: **Paddle, Stripe, bKash, SSLCommerz, EPS** (EPS = Easy Payment System, eps.com.bd).
- Admin › Billing › Payment gateways: one card per gateway with keys set/missing, sandbox or live, currency, "Test connection", and an on/off switch that will not turn on while keys are missing.
- Keys stay in `api/.env`, never in the admin UI or the database (same rule as Paddle).
- At checkout the customer sees only enabled gateways: card (USD) via Paddle or Stripe; bKash, SSLCommerz, EPS in BDT.
- **Paddle and Stripe renew automatically. The taka gateways are prepaid per month or year: an invoice is emailed 7 days before the period ends; unpaid at the end means the usual grace, then the container drops to the free plan.** The user confirmed an invoice each month is fine.
- Each plan gets a BDT price set by the admin on Plans & pricing (no live conversion).
- Switching a gateway off only stops new payments with it. Existing subscriptions continue; a taka customer's next invoice offers whichever taka gateways are still on.
- Build order: switches page and taka renewals with bKash and SSLCommerz first, then EPS and Stripe.

## Calls I made (the user can overturn them)

- **One local subscription model for every gateway except Paddle.** `gateway_subscriptions` (container, plan, interval, gateway, currency, amount, status, period, cancel at period end, external id) and `gateway_invoices` (number, period, amount, status, paid with which gateway, pay token) with `gateway_payment_attempts` (one per redirect to a gateway; unique merchant transaction id; raw verification response). Paddle keeps Cashier's tables untouched.
- **Payment is only trusted after a server-to-server check**: bKash *execute*, SSLCommerz *validation API*, EPS *CheckMerchantTransactionStatus*, Stripe signed webhooks. Browser return URLs never mark anything paid by themselves; amounts and currency are compared with the invoice.
- **Taka plan changes take effect at the next renewal** (the next invoice uses the new plan). Stripe changes apply at once with proration, like Paddle.
- **Grace for an unpaid taka renewal: 7 days** (`payments.grace_days` setting). Paying during grace continues from the old period end.
- **Phone number**: SSLCommerz and EPS require one, so the checkout asks for it when a taka gateway is picked and stores it on the workspace (`billing_phone`).
- Gateway on/off flags are platform settings (`payments.<gateway>.enabled`), audited like other settings. Paddle defaults to on, the rest to off.
- Stripe uses Checkout in subscription mode with inline `price_data` (USD amounts from the existing plan prices), no product sync. Card changes go through the Stripe billing portal.
- Container deletion stops local billing too: Stripe subscriptions are cancelled at once; taka subscriptions end and their open invoices are voided.
- No new PHP packages: every gateway is called with Laravel's HTTP client so tests use `Http::fake()`.

## Non-goals

- bKash auto-debit (agreements), SSLCommerz recurring, refunds through the taka gateways (refunds are done in the gateway's own portal and recorded by the admin), multi-currency for Paddle.

## Anti-goals

- A container marked paid without a verified payment.
- Gateway secrets reaching the browser, logs or the database.

## Left to the builder

Exact endpoint payloads per gateway (from each gateway's docs and EPS's official `EPS_Laravel` sample), invoice numbering format, email copy, and the layout of the new admin pages within the existing style.

## Results (13 Dec 2026)

Built on branch `payment-gateways` as planned in `docs/superpowers/plans/2026-12-12-payment-gateways.md`.

- **Verified by tests (`Http::fake`):** each gateway's requests and verification, checkout to activation, an underpaid amount, the same return arriving twice, a cancelled return, a payment after the subscription ended, renewal invoices 7 days ahead, grace and then Free, paying during grace, cancel at period end, abandoned checkouts, Stripe webhooks (bad, stale and replayed signatures), the customer API across gateways, and the admin switches.
- **Verified in the browser:** Admin › Payment gateways (cards, missing keys, Test connection, the Subscriptions and Invoices tabs), the BDT price section on a plan, and the customer billing page.
- **Not verified yet:** a real sandbox payment with any gateway. Each needs the merchant's sandbox keys in `api/.env` and, for return URLs, IPN and webhooks, a public URL for the API. The customer checkout dialog was not clicked through in the browser either: the admin's own workspace has no container to upgrade.
- The EPS request signing follows EPS's official `EPS_Laravel` sample (HMAC-SHA512 with the hash key, base64, of the username or the merchant transaction id). Confirm with EPS sandbox keys.
