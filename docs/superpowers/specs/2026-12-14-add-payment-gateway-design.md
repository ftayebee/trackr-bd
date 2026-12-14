# Add payment gateway (admin)

## Intent
On Admin → Billing → Payment gateways the admin adds the gateways they want instead of seeing all five fixed cards:
an "Add payment gateway" button opens a form whose first field is the gateway type; choosing it shows exactly that
type's fields. Builds on the keys-in-admin work (2026-12-14-gateway-keys-in-admin-design.md).

## Decided with the user
- One of each type (Paddle, Stripe, bKash, SSLCommerz, EPS). The type list is the gateways Trackr has code for; new
  providers (Nagad, aamarPay…) are added as new types on request.
- The page shows only added gateways, plus the Add button (hidden when every type is added) and an empty state.
- Add form: Gateway (types not yet added) → that type's fields, Sandbox/Live where it has one, webhook URL to copy for
  Paddle/Stripe. Save adds the card; it stays off until switched on (switching on still needs every field).
- Each card: Edit keys (same form, type fixed), Test connection, on/off switch, Remove.
- Remove deletes its panel keys and mode, switches it off and takes it off the page. Refused while it has live
  subscriptions.
- A gateway already set up through .env, switched on, or with live subscriptions counts as added, so nothing that works
  today disappears. Once removed it stays hidden (and off) even if .env has keys, until added again.

## Approaches
1. **An explicit "added" flag per type on top of the existing keys store (chosen).** Unset → derived from today's state;
   Save sets it, Remove clears it. Small, keeps every gateway's code as is.
2. A gateways table with one row per added gateway: the shape for several of a type, which was ruled out.
3. Front-end only (hide cards with nothing set): can't express "removed although .env has keys", and Remove wouldn't stick.

## Left to the builder
Dialog layout, wording, where the empty state points.
