# Pay for the chosen plan after sign-up, and upgrade from the customer panel

## Why

A customer who clicks "Choose Pro" on the pricing table registers and lands on the dashboard on Free, without paying. Two causes:

- Every pricing button links to a bare `/register`, so the chosen plan is lost.
- A subscription belongs to a container (one site), and a new account has none until it verifies its email and creates one. Payment only ever happens if the customer later finds the Upgrade button, which sits only in one container's sidebar.

The owner wants: pick a plan, register, pay, then the dashboard. Also: plan upgrade options visible in the customer panel, not only inside one container page.

## Goals

- The plan, interval (month/year) and currency (BDT/USD) picked on the pricing table survive registration and email verification, even when the verification link is opened on another device.
- After verification, a customer with a chosen paid plan goes straight to creating their container, with a note naming the plan and price, and then straight into checkout for that plan.
- After paying, they land on the container's page on the paid plan ("Payment received").
- Upgrading is easy to find: the container list and the Billing page offer it for each container.

## Non-goals

- Paying before a container exists (billing stays per container).
- Changing how checkout, gateways, webhooks or plan changes work.
- Any change for "Start free" sign-ups.

## Anti-goals

- Locking the dashboard until payment. Decided by the owner: if the customer leaves checkout without paying, the container stays on Free and a reminder offers to finish paying.
- Nagging a customer who is already on a paid plan.

## Approaches

1. **Carry the choice through sign-up, pay right after the first container (picked).** Reuses the existing per-container checkout and the plan picker as-is.
2. **Pay before any container exists.** Needs subscriptions that are not tied to a container and a later attach step; rewrites billing for existing subscriptions. Rejected: much bigger and riskier.
3. **Keep the choice in the browser only (localStorage).** Simpler, but lost when the verification email is opened on a phone. Rejected.

## Design

- **Pricing table**: each paid plan's button links to `/register?plan=<code>&interval=<month|year>&currency=<BDT|USD>` using the toggles' current values. "Start free" stays `/register`. The landing domain form keeps `?site=`.
- **Login/register**: carry these query values (as today with `site`); register sends `plan`, `interval`, `currency` with the sign-up form.
- **API**: a nullable JSON column `intended_plan` on `users` (`{plan, interval, currency}`), set at registration only when `plan` is an existing, active, non-free plan code and interval/currency are valid; anything else is ignored silently (never blocks sign-up). `/me` exposes `intended_plan` only while no container in the user's workspaces is on a paid plan; once one is, it reads `null`. `DELETE /api/v1/me/intended-plan` clears it ("Stay on Free").
- **After verification / on `/app`**: a customer with `intended_plan` and no containers is sent to `/app/containers/new`, which shows "You chose Pro · ৳1,500/month. You'll pay right after this step." After the container is created, it goes to `/app/containers/<id>?upgrade=<plan>&interval=<interval>&currency=<currency>`.
- **Container page**: `?upgrade=...` opens the existing plan picker with that interval selected, the payment method matching the currency pre-selected when one is enabled, and the plan highlighted. The customer clicks pay (entering a phone number if the taka gateway needs one), exactly as today. The query is removed after use.
- **Reminder**: while `intended_plan` is set and a container exists, the container list shows a banner "Finish paying for Pro" with "Pay now" (opens that picker on the first container) and "Stay on Free" (clears it).
- **Upgrade entry points**: the container list shows an "Upgrade" link next to the plan name of each Free container (for people who can manage billing); the Billing page gets a "Plans" section listing each container, its plan and an "Upgrade" / "Change plan" button. Both open the container page's picker (`?upgrade=1`).

## Left to the builder

Copy wording, the banner's styling, and test layout, following the existing components.
