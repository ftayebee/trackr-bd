# Add payment gateway — plan

**Spec:** docs/superpowers/specs/2026-12-14-add-payment-gateway-design.md · executed natively on branch add-payment-gateway.

1. API (tests first, tests/Feature/Admin/PaymentGatewayAddRemoveTest.php):
   - Settings registry: managed bool `payments.<gw>.added` for every type (no default use: "unset" is read with Settings::has).
   - Row gains `added`: stored flag if set, else any field set (panel or .env) || switched on || live subscriptions.
   - `PUT …/{key}/credentials` sets added = true (an empty body adds the card).
   - `DELETE /api/v1/admin/payment-gateways/{key}`: 422 with live subscriptions; else clear panel fields + sandbox,
     enabled = false, added = false; audit `payment_gateway.removed`; returns the row.
   - `PATCH …/{key}` enabling a not-added gateway → 422 "Add it first".
   Tests: derived added (nothing set → false; .env key → true; switched on → true); save adds; remove clears, hides,
   switches off, keeps hidden despite .env; remove refused with live subscription; enabling not-added refused; 404s;
   audit names no values.
2. Web: `added` in PaymentGatewayRow; util `addableGateways(rows)` (+ vitest); keys form moved into a UiModal used for
   Add (Gateway select first) and Edit; page lists added rows only, Add button, empty state, Remove with confirm.
3. Checks: API suite, pint (changed files), vitest, vue-tsc, Playwright desktop; browser check; fresh review; commit.
