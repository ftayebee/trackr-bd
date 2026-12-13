# Payment gateway keys in the admin panel

## Intent
The admin connects Paddle, Stripe, bKash, SSLCommerz and EPS from Billing → Payment gateways by typing each
gateway's own keys, instead of editing api/.env and redeploying.

## Goals
- Each gateway card has a Connect / Edit keys form with exactly that gateway's fields:
  Paddle (API key, webhook secret, client-side token), Stripe (secret key, webhook secret),
  bKash (app key, app secret, username, password), SSLCommerz (store ID, store password),
  EPS (username, password, hash key, merchant ID, store ID).
- Sandbox / Live switch per gateway (not Stripe: its key says which).
- Saved secrets show as "set ••••ab12"; a blank field keeps the saved value; Remove clears it.
  Non-secret IDs (SSLCommerz store ID, EPS merchant/store ID, Paddle client-side token) show in full.
- Paddle and Stripe cards show the webhook URL to paste, with a copy button.
- "Missing in api/.env: BKASH_APP_KEY…" becomes "Missing: App key, …" (field labels).
- Saved keys apply at once: in the request that saves them, at app start, and before each queued job.

## Rules
- A value saved in the panel wins; .env stays the fallback, so today's setups keep working. Removing a
  panel value falls back to .env again.
- Secrets are encrypted at rest (the existing Settings store) and never returned by the API (last 4 only).
- Only platform admins; the audit log records which fields changed, never values.
- Turning a gateway on is still a separate switch, refused until every field is set.

## Non-goals
- No new gateways; no change to checkout, webhooks or invoices. No per-plan Paddle price IDs here.

## Approaches
1. **Settings store + config overlay (chosen):** store fields as managed `payments.<gateway>.<field>` settings
   and write them over the config values the gateways already read. Gateway code is untouched.
2. Gateways read Settings directly: touches every gateway and Paddle/Cashier internals that read config.
3. Write keys into api/.env from the panel: needs a writable env file and a restart; fragile in Docker.

## Left to the builder
Field catalogue location, endpoint shape, form layout within the card.
