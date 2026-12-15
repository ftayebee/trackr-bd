# Billing periods (1/3/6/12 months) and a USD switch: design

Approved in conversation on 2026-12-15 ("Yes, build it").

## Why
Trackr sells to Bangladeshi customers through EPS (taka). USD (Paddle, Stripe) should disappear from the
site for now but come back with one switch. Longer prepaid periods, cheaper per month, should get customers
to pay upfront; the owner sets each period's discount.

## Goals
- Settings → Billing: **Offer USD** switch (production: off). Off: the pricing table has no currency switch and
  shows taka only; the in-app picker lists only taka payment services; USD checkout and USD sign-up intent are refused.
- Settings → Billing: one row per period (3 months, 6 months, 1 year), each with on/off and a discount %.
  Defaults: 5%, 10%, 17%. Monthly is always on.
- Each plan keeps one taka price, the monthly one. A period costs monthly × months × (1 − discount), rounded to
  whole taka. Pro: ৳2,847 / 3 months, ৳5,395 / 6 months, ৳9,950 / year.
- Pricing table and in-app picker: the same period switch with "-X%" per period; the card shows the per-month
  headline and "billed ৳X every 3 months" / "yearly".
- Existing subscriptions keep their period; at renewal they pay the current price for it (even if the period was
  later switched off).

## Non-goals
- 3- and 6-month periods for USD. USD stays Monthly and Yearly (Paddle/Stripe prices per interval, unchanged).
- Per-plan discounts. Discounts are global.
- Changing request limits: quotas stay monthly windows whatever the period.

## Approaches
1. **Computed from monthly + global discount (chosen).** One source of truth; the admin edits a % once.
2. Per-plan typed price for every period (like today's annual box). More boxes, prices drift apart, and the owner
   asked for a discount % in settings.
3. Discount stored per plan. Not asked for; more UI.

## Decisions (builder's calls, stated to the owner)
- Interval codes: `month`, `quarter`, `half`, `year` (fit the existing `string(8)` columns).
- `billing.usd_enabled` defaults to **true** in code (existing installs and tests keep USD); production is set
  to off at deploy. The admin page shows the switch.
- Rounding: to the nearest whole taka.
- The per-plan annual taka box is removed from the plan editor; `price_bdt_year` stays in the table, unused.
- When a period is off it is hidden everywhere and refused at checkout and sign-up; renewals of subscriptions
  already on it still work.
