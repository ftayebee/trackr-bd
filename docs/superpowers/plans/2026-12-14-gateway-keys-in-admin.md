# Gateway keys in admin — plan

**Spec:** docs/superpowers/specs/2026-12-14-gateway-keys-in-admin-design.md

1. `App\Services\Payments\GatewayCredentials`: field catalogue per gateway (label, .env name, config paths,
   secret flag); `apply()` overlays stored values on config (remembering .env originals so Remove falls back);
   `forAdmin($key)` field states; `labelsFor($key, $envNames)`.
   Settings registry: managed `payments.<gw>.<field>` (secret where needed) and `payments.<gw>.sandbox`.
   `Settings::applyRuntimeConfig()` = mail + payments; called at boot, after `set()`, and on `Queue::before`.
   Tests: save connects, blank keeps, Remove falls back to .env, encrypted at rest, never echoed, audit has names
   only, sandbox switch, Paddle sets cashier.* too, unknown field 422, unknown gateway 404, non-admin 403.
2. `PUT /api/v1/admin/payment-gateways/{key}/credentials` {values, clear, sandbox}; row gains `fields`,
   `webhook_url`, `sandbox_switch`; `missing` becomes labels; messages say "Fill in: …".
3. Web: `PaymentGatewayRow` type; card form (Connect / Edit keys, fields, Sandbox/Live, webhook copy, Save,
   Remove); helper `credentialsBody()` unit-tested; page subtitle updated.
4. Checks: API suite, pint, vitest, vue-tsc, Playwright desktop; browser check local; fresh review.
