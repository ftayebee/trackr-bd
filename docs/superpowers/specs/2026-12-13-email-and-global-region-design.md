# Customer email and the Global region: design

Date: 2026-12-13. Status: approved in conversation and reviewed; awaiting the user's sign-off on this doc.

Two independent pieces of work, built in this order: **A. Global region** (small), then **B. Customer email** (project).

---

## A. Global region

### Why

Stape offers Europe, US East, US West and Global, and a Stape container with no region chosen becomes Global. Trackr customers coming from Stape expect the same four choices. Global must be a visible, selectable option (not a hidden fallback) so nobody is confused about where their container is.

### Today

- Regions `eu`, `usw`, `use` are seeded in `api/database/seeders/CatalogSeeder.php` with ingress host `{code}.{TRACKING_BASE_DOMAIN}`.
- `GET /api/v1/regions` lists active regions ordered by name; `web/app/pages/app/containers/new.vue` preselects the first one.
- Admin setting `defaults.region` (default `eu`, `app/Support/SettingsRegistry.php`) is used when a container is created without a region.
- The landing page mirrors the list in `web/app/data/landing/regions.ts`, with names in `web/i18n/locales/{en,bn}.json` under `regions.<code>`, and draws them in `components/landing/art/RegionMap.vue`.
- In production every region runs on the same VPS. The `*.trk.trackr.bd` DNS wildcard already covers any `<code>.trk.trackr.bd`.

### Goals

- A fourth region, code `global`, name "Global", location "Worldwide", ingress `global.{TRACKING_BASE_DOMAIN}`.
- Global is listed **first** on the new-container page and **preselected**, with the hint "Best if your visitors are spread across countries." Customers can still choose any other region.
- `defaults.region` becomes `global` (both the registry default and the stored value, if it is still `eu`).
- Landing page (English and Bangla) lists Global too.

### Non-goals

- No geo-routing or multi-server setup behind Global. It is served from the same VPS as every other region today. (Known gap: the label promises more than the infrastructure delivers; acceptable for now.)
- Existing containers keep their region. The region still cannot be changed after creation.

### Design

- Seeder adds the `global` row (idempotent, like the others). Region ordering: add a `sort` column (or order with `global` first) so the API returns Global first and the rest by name. Builder's call which.
- `new.vue` keeps "preselect the first region"; with Global first, that is Global. Add the hint text under the Global option.
- A data migration sets the stored `defaults.region` setting to `global` only if it is still `eu`, so an admin's deliberate choice is kept.
- `regions.ts` gets `{ code: 'global', location: 'Worldwide' }` first; `regions.global` is added to both locale files ("Global" / "গ্লোবাল"). `RegionMap.vue` has no single point for Global: show it as a label or legend item rather than a map dot. Builder's call on the look.
- Tests: regions endpoint order, container creation with no region uses `global`, landing page lists Global in both languages.

---

## B. Customer email

### Why

Trackr needs to email customers reliably and look professional doing it: email verification at sign-up, domain status, invoices and payments, plan expiry, usage limits and security notices. Today mail is not really sent in local dev (`MAIL_MAILER=log`), verification is off, and every email uses Laravel's unbranded default look.

### Today

- **Sending settings:** Admin → Settings → Email holds SMTP host, port, username, password, encryption (`tls`/`ssl`) and From address/name. `Settings::applyMailConfig()` applies them at boot, overriding `.env`. There is a "send test email" action (`TestEmail`).
- **Existing emails** (all `MailMessage` with the default theme): `DomainStatusChanged` (active / failed), `DomainLimitNotification` (started / reminder / ended), `UsageLimitNotification` (warn / over / paused), `InvoiceIssued`, `InvoiceOverdue`, `PaymentReceived`, `PaymentFailed`, `WorkspaceInvitationNotification`. Plus `PlatformEventMail`, the customer-configured alert channel email.
- **Recipients:** billing emails go to workspace members with role `owner` or `billing` (`LocalBilling::billingContacts`); others to the members each service picks today.
- **Auth:** Fortify. `Features::emailVerification()` is commented out; `User` does not implement `MustVerifyEmail`. Password reset uses Laravel's default `ResetPassword` notification, with the link pointed at the Nuxt `/reset-password` page (`AppServiceProvider`).
- **Company settings** available for the footer: `company.legal_name`, `company.address`, `company.support_email`, `company.logo_url`.

### Sending: the Stalwart server on the VPS

The user chose the mail server already on the VPS (free) over a hosted provider.

- Stalwart (`fastsheba-mail-stalwart`, admin UI at `https://mail.fastsheba.com.bd`), owned by the fastsheba project. SMTP 25 and 465 published on 187.126.126.240; 587 is not published.
- Reverse DNS for 187.126.126.240 is `mail.fastsheba.com.bd`. Outbound port 25 is open. fastsheba already sends from it with SPF and DMARC.
- `trackr.bd` has no MX, SPF, DKIM or DMARC records today.

Setup (operations, not code):

1. **Stalwart, over SSH:** add domain `trackr.bd`, create two mailboxes, `no-reply@trackr.bd` (Trackr's sender) and `support@trackr.bd` (a real inbox for customer replies and support), and generate a DKIM key for `trackr.bd`. Claude prepares the script and runs it over SSH in the user's own terminal. The script asks the user for the Stalwart admin password and each mailbox password (hidden input), so Claude never sees them. The fastsheba owner must be OK with this. (User's decision, 2026-12-13.)
2. **Cloudflare DNS for `trackr.bd` (Claude, at the user's OK):**
   - SPF: `v=spf1 ip4:187.126.126.240 -all`
   - DKIM: the TXT record Stalwart gives.
   - DMARC: `v=DMARC1; p=none; rua=mailto:support@trackr.bd`; tighten to `quarantine` after a few clean weeks.
   - MX: `trackr.bd` → `mail.fastsheba.com.bd` (priority 10), so `support@trackr.bd` receives mail. The user reads it in Stalwart's webmail or any IMAP client (`mail.fastsheba.com.bd`, port 993).
3. **Trackr Admin → Settings → Email (the user enters it):** host `mail.fastsheba.com.bd`, port 465, encryption `ssl`, username/password of `no-reply@trackr.bd`, From `no-reply@trackr.bd`, From name "Trackr". Set `company.support_email` to `support@trackr.bd`, which makes it the Reply-To on every email.
4. **Check before turning verification on in production:** send test emails to Gmail and Outlook addresses; confirm they arrive in the inbox and the headers show SPF, DKIM and DMARC pass. Confirm the API container can reach `mail.fastsheba.com.bd:465` from inside Docker.

Known risks, accepted: Trackr and fastsheba share one sending IP, so either one's spam reputation affects the other; a new sending domain may land in spam at first.

### Goals

1. **One branded layout for every email.** Trackr logo, teal accent matching the console, one clear primary button, a plain-text version of every email, and a footer with company name and address, a support contact, and one line on why the reader got the email. Renders well in Gmail (web and app), Outlook and Apple Mail, light and dark mode.
2. **Reply-To** on every email: `company.support_email` when it is set.
3. **Email verification on.** New sign-ups get a verification email. Unverified users can sign in and look around, but **cannot create containers** until verified; the console shows a banner with "Resend verification email". The verification link opens the Nuxt app, which completes verification and confirms it.
4. **New emails:**
   - Verify your email address
   - Welcome (sent once, after verification): what to do first (create a container, connect a domain), link to docs and support.
   - Password reset (branded replacement for Laravel's default).
   - Security alert: "Your password was changed", "Your email address was changed" (to the old address) and "Two-factor authentication was turned on / off", to the account's own email, with "If this wasn't you" guidance.
   - Plan ends in 3 days: when a paid plan is set to end (a complimentary plan reaching `comped_until`, or a subscription cancelled at period end). Says what moves to Free and what stops working.
   - Moved to Free: when a container is moved to the Free plan because a comp expired, an overdue invoice's grace ended, or a subscription ended. Says what changed and how to upgrade again.
5. **Existing nine emails** (and `PlatformEventMail`) moved onto the new layout, with subjects and wording tightened. Facts and triggers stay the same.
6. **Language:** English only.

### Non-goals

- No marketing or newsletter email, no unsubscribe management (all emails here are transactional or account-required).
- No receiving mail on `trackr.bd` beyond the `support@trackr.bd` inbox. `no-reply@` replies are not read.
- No Bangla emails yet.
- No change to when existing emails are triggered or who receives them.

### Anti-goals (would count as failure even if it "works")

- Existing users locked out or nagged: every user who exists before verification is switched on is marked verified.
- Verification emails landing in spam at launch: verification is not switched on in production until the inbox check above passes.
- Anything changed in fastsheba's mail setup beyond adding the `trackr.bd` domain and account.

### Approaches considered

| Approach | Trade-off | Decision |
|---|---|---|
| Hosted provider (Brevo / Resend free tiers) | Best inbox placement and bounce reporting; needs a new account | Not chosen: user wants the existing VPS server |
| **Stalwart on the VPS over SMTP 465** | Free, already running; shared IP reputation with fastsheba | **Chosen by the user** |
| Join the Trackr API container to fastsheba's Docker network and use internal 587 | Avoids the public hop; couples Trackr's compose to another project's network | Not chosen: 465 via the public hostname needs no changes on either side |

For the templates: Laravel's markdown mail components with a published, customised theme (`vendor:publish --tag=laravel-mail`) for the shared layout, so existing `MailMessage` notifications pick up the branding with minimal changes. Builder may use custom Blade views for emails that need richer layouts (e.g. an invoice summary table) as long as they share the same layout.

### Decided by the user

- Send through the VPS Stalwart server, as `no-reply@trackr.bd`; `support@trackr.bd` is a real inbox and the Reply-To.
- Mailboxes are created over SSH, and the script asks the user for passwords.
- Global region selectable, first and preselected.
- The list of new emails above; unverified users can't create containers; English only.

### Settled after the doc review (Claude's calls)

- **Switching verification on.** A new admin setting `signup.require_verification` (on the existing Sign-up card) (default off) controls it at runtime, so the code can be deployed before the inbox check passes. A migration marks every existing user verified. While the setting is off, new sign-ups are marked verified on creation and no verification email is sent, so nobody who signs up before switch-on is ever blocked. While it is on, sign-ups get the verification email, the banner shows, and container creation is blocked until verified. The "Welcome" email goes out after verification when the setting is on, and straight after sign-up when it is off.
- **Changing your email address.** Standard behaviour: the new address must be verified (when the setting is on). The block only stops *creating* containers; existing containers keep running. The old address gets a security alert ("Your email address was changed"). Same for an admin changing a user's email.
- **Moved to Free alongside limit emails.** Moving to Free can trigger the existing domain-limit and usage-limit emails in the same run. They stay separate (each has its own grace date and action), as the doc keeps existing triggers unchanged. "Moved to Free" says that separate emails about domain or usage limits may also arrive.
- **Recipients** of "Plan ends in 3 days" and "Moved to Free": `billingContacts` (workspace members with role `owner` or `billing`), like the other billing emails.
- **If the API container can't reach `mail.fastsheba.com.bd:465`** through the public IP: add an `extra_hosts: mail.fastsheba.com.bd:host-gateway` entry in Trackr's own compose file. That changes nothing on fastsheba's side, and the TLS certificate name still matches.
- **Global hosts:** containers in Global get hosts like `{public_id}.global.trk.trackr.bd`. These are covered by the existing `*.trk` DNS wildcard and the gateway's own certificates, so no infrastructure work is needed.

### Left to the builder (Claude's calls, marked as such)

- Verification link format: signed API URL wrapped in a Nuxt `/verify-email` page that calls the API. (Claude's call.)
- Users who accept a workspace invitation sent to their own address are marked verified, since the invite proves the address. (Claude's call.)
- Logo for email: a PNG generated from the repo's `TRACKR BD Logo with Server Chart.png` and served from the web app (e.g. `/email/logo.png`); `company.logo_url` overrides it when set. Email clients don't show SVG reliably. (Claude's call.)
- Exact hook points for "plan ends in 3 days" and "moved to Free" across comp expiry, local (taka) billing, Paddle and Stripe paths; send each at most once per container per event.
- Whether the new notifications are queued (the eight existing notifications already implement `ShouldQueue`; follow that).
- Local dev: keep `MAIL_MAILER=log` by default; optionally add Mailpit to the local Docker setup for previewing emails.
- A local preview route or command for rendering every email with sample data, for design review.
