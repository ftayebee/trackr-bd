# Customer email and the Global region: implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a selectable, preselected Global region, then give Trackr professional branded email: a shared layout, email verification behind an admin switch, new account/security/plan emails, and the existing emails restyled, sent through the VPS Stalwart server.

**Architecture:** Global is a fourth seeded region with a `sort` column so it lists first. Email uses Laravel's markdown mail with published, customised `mail` and `notifications` views and a `trackr` theme; every notification builds a `TrackrMailMessage` (a `MailMessage` subclass that adds the "why you got this" line). Verification is Fortify's `emailVerification` feature plus `User implements MustVerifyEmail`, made switchable by a setting that decides whether new users start verified. Plan notices live in one `PlanNotices` service called from the three places a container drops to Free and from an hourly `plans:notify-ending` command.

**Tech Stack:** Laravel 13, Fortify, Sanctum, PHPUnit feature tests (`api/`); Nuxt 4, Tailwind v4, @nuxtjs/i18n, Vitest/Playwright (`web/`). PHP is `C:\xampp\php\php.exe`; Composer is `.tools/composer.phar`.

**Spec:** `docs/superpowers/specs/2026-12-13-email-and-global-region-design.md`

## Global Constraints

- Global region: code `global`, name `Global`, location `Worldwide`, ingress `global.{TRACKING_BASE_DOMAIN}`; listed first and preselected; hint text exactly `Best if your visitors are spread across countries.`
- `defaults.region` default becomes `global`; a stored value is changed only if it is still `eu`.
- Existing containers keep their region; region still can't be changed after creation.
- Sender: `no-reply@trackr.bd`, From name `Trackr`, Reply-To `company.support_email` when set.
- Every email: logo, teal accent, one primary button, plain-text alternative, footer with company name + address + support contact + one "why you got this" line.
- English only. No marketing email, no unsubscribe. The only inbox is `support@trackr.bd` (replies to `no-reply@` aren't read).
- Mailbox passwords and the Stalwart admin password are typed by the user into hidden prompts in their own terminal. Claude never handles them.
- Verification switch: setting `signup.require_verification` (bool, default `false`). This is the spec's `auth.require_verification`, placed in the existing `signup` group so it appears on the Sign-up card in Admin → Settings.
- Unverified users can sign in but can't create containers; existing containers keep running.
- Existing triggers and recipients of the nine existing emails don't change.
- Billing-type notices go to workspace members with role `owner` or `billing`.
- New notifications implement `ShouldQueue`, like the existing ones.
- Nothing changes in fastsheba's Stalwart setup except adding the `trackr.bd` domain and `no-reply@trackr.bd` account (done by the user).
- Restart the local queue worker after code changes before manual checks (it caches old code).

## Review Focus

1. **Verification link opened while signed out, or signed in as someone else:** signed out → sent to login, then back to finish; wrong account → a clear "this link is for another account" message, no 500. (Task 7 browser check, Task 5 test.)
2. **Expired or tampered verification link:** the page says the link has expired and offers "Send a new link", not a raw 403. (Task 5 test `test_tampered_verification_link_is_rejected`, Task 7 page.)
3. **SMTP down at sign-up:** registration still succeeds because every new notification is queued. (Task 5 test `test_registration_succeeds_when_mail_transport_fails`.)
4. **"Plan ends in 3 days" across hourly runs, a changed end date, and a container that is both comped and cancelling:** exactly one email per container per end date. (Task 8 tests.)
5. **Email changed while verification is off (by the user or an admin):** the account stays verified and can still create containers. (Task 6 tests.)

---

## Part A: Global region

### Task 1: Global region in the API

**Files:**
- Create: `api/database/migrations/2026_12_13_100000_add_sort_to_regions_and_global_default.php`
- Modify: `api/app/Models/Region.php`, `api/database/seeders/CatalogSeeder.php`, `api/app/Http/Controllers/Api/CatalogController.php`, `api/app/Support/SettingsRegistry.php`
- Test: `api/tests/Feature/RegionsTest.php` (new), `api/tests/Feature/Admin/SettingsTest.php`

**Interfaces:**
- Produces: `regions.sort` (unsigned small int, default 100); `GET /api/v1/regions` ordered by `sort`, then `name`; region `global` with `sort` 0, others 10.

- [ ] **Step 1: Write the failing tests**

`RegionsTest::test_global_is_listed_first` (seed `CatalogSeeder`; `getJson('/api/v1/regions')` → `data.0.code` is `global`, `data.0.name` `Global`, `data.0.location` `Worldwide`, 4 items).
`RegionsTest::test_container_without_region_lands_in_global` (post a container with no `region` → `region.code` is `global`, and the built-in domain's `expected_target` is `global.` + base domain).
`SettingsTest::test_defaults_returned_when_unset`: update to expect `defaults.region` = `global`.
`RegionsTest::test_migration_moves_stored_eu_default_to_global` and `..._keeps_a_deliberate_choice`: store `defaults.region` = `eu` (resp. `usw`), run the migration's `up()`, assert `global` (resp. `usw`).

- [ ] **Step 2: Run them, expect failures**

Run: `C:\xampp\php\php.exe artisan test --filter="RegionsTest|SettingsTest"` (in `api/`). Expected: FAIL (no `global` region, default `eu`).

- [ ] **Step 3: Implement**

Migration: add `sort` column; in `up()` update the stored setting row for `defaults.region` from `eu` to `global` only if it is `eu` (use the same storage `Settings` reads; clear its cache). Add `sort` to `Region`'s `Fillable`. Seeder: add `['code' => 'global', 'name' => 'Global', 'location' => 'Worldwide', 'provider' => 'hetzner', 'sort' => 0]` first, `sort => 10` on the others. `CatalogController::regions` orders by `sort` then `name`. Registry default `'global'`.

- [ ] **Step 4: Run the tests, expect PASS; run the full API suite**

Run: `C:\xampp\php\php.exe artisan test`. Expected: all pass (fix any test that assumed `eu` was the default).

- [ ] **Step 5: Commit** `api: Global region, listed first and the default`

### Task 2: Global region in the web app

**Files:**
- Modify: `web/app/pages/app/containers/new.vue`, `web/app/data/landing/regions.ts`, `web/i18n/locales/en.json`, `web/i18n/locales/bn.json`, `web/app/components/landing/art/RegionMap.vue`
- Test: `web/tests/unit/regions.test.ts` (new)

**Interfaces:**
- Consumes: `GET /api/v1/regions` order from Task 1 (Global first).
- Produces: `REGIONS[0]` = `{ code: 'global', location: 'Worldwide' }`; locale keys `regions.global` = `Global` (en) / `গ্লোবাল` (bn).

- [ ] **Step 1: Write the failing test** `regions.test.ts`: `REGIONS[0].code === 'global'`; both locale files have a non-empty `regions.global`; every `REGIONS` code has a name in both locales.
- [ ] **Step 2: Run** `npm run test:unit -- regions` (in `web/`). Expected: FAIL.
- [ ] **Step 3: Implement.** Add Global to `REGIONS` and both locales. In `new.vue`, keep preselecting `regions[0]` and show the hint `Best if your visitors are spread across countries.` under the Global option. In `RegionMap.vue`, show Global as a legend label (no map dot).
- [ ] **Step 4: Run** `npm run test:unit` and `npm run test:e2e -- i18n content`. Expected: PASS (update any landing test that counted three regions).
- [ ] **Step 5: Check in the browser:** new-container page shows Global first and selected, with the hint; `/` and `/bn` list Global. Screenshot.
- [ ] **Step 6: Commit** `web: Global region on the new-container page and the landing page`

---

## Part B: Customer email

### Task 3: Branded email layout

**Files:**
- Create: `api/app/Notifications/Messages/TrackrMailMessage.php`, `api/app/Support/MailBranding.php`, `api/app/Console/Commands/PreviewMail.php`, `api/resources/views/vendor/mail/**` (published, edited), `api/resources/views/vendor/notifications/email.blade.php` (published, edited), `api/resources/views/vendor/mail/html/themes/trackr.css`, `web/public/email/logo.png`
- Modify: `api/config/mail.php` (`markdown.theme` → `trackr`), `api/app/Support/Settings.php` (`applyMailConfig`), `api/app/Providers/AppServiceProvider.php` (view composer)
- Test: `api/tests/Feature/MailLayoutTest.php` (new)

**Interfaces:**
- Produces:
  - `TrackrMailMessage extends MailMessage` with `reason(string $why): static` (stores `viewData['reason']`). Every customer notification's `toMail()` returns one.
  - `MailBranding::logoUrl(): string` (`company.logo_url` if set, else `rtrim(config('platform.frontend_url'),'/').'/email/logo.png'`), `MailBranding::footer(): array{name:string,address:string,support:string}` (legal name falls back to `Trackr`).
  - `php artisan mail:preview {--dir=}` renders every customer email with sample data to HTML files (default `storage/app/mail-previews/<name>.html`) and prints the paths. Tasks 4–8 register their emails in its list.

- [ ] **Step 1: Write the failing tests**
  - `test_notification_uses_trackr_layout`: render `(new TrackrMailMessage)->subject('Hi')->line('Body')->action('Open', 'https://x.test')->reason('You have a Trackr account.')` via `->render()`. Assert the HTML contains `MailBranding::logoUrl()`, `You have a Trackr account.`, the company legal name and support email set through `Settings::set`, the teal accent colour from the theme, and not the word `Laravel`.
  - `test_plain_text_version_exists`: `TrackrMailMessage` rendered for text (use `Mail::fake()` + `Notification::route('mail', ...)` + assert the sent message has a text part containing `Body`).
  - `test_reply_to_is_support_email`: set `company.support_email`, call `Settings::applyMailConfig()`, assert `config('mail.reply_to.address')` equals it; empty support email → no reply-to.
  - `test_preview_command_writes_files`: `artisan('mail:preview', ['--dir' => $tmp])` exits 0 and writes at least one `.html` file.
- [ ] **Step 2: Run** `C:\xampp\php\php.exe artisan test --filter=MailLayoutTest`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - `php artisan vendor:publish --tag=laravel-mail --tag=laravel-notifications`, then edit: header shows the logo image (alt `Trackr`, 160 px wide) linking to the frontend URL; button colour is the console's teal (take the value from `web/app/assets/css` `--color-signal`); the notification view drops "Regards, Laravel" for `— The Trackr team`, keeps the "trouble clicking" subcopy, and adds the `reason` line plus footer (company name, address, `Questions? Write to <support email>`) from a view composer on `notifications::email` that supplies `MailBranding::footer()` and `logoUrl()`. Table-based, inline-safe CSS; add `color-scheme: light dark` meta and a dark-mode media block in `trackr.css`.
  - Logo PNG: resize `TRACKR BD Logo with Server Chart.png` (repo root) to 320 px wide with PHP GD (script in the scratchpad, not the repo) → `web/public/email/logo.png`. Look at the result before committing.
  - `applyMailConfig()`: set `mail.reply_to` from `company.support_email` (run that part even when `mail.host` is empty).
- [ ] **Step 4: Run** the test file, then the full API suite. Expected: PASS.
- [ ] **Step 5: Run** `mail:preview` and open the output in the browser pane, light and dark (`resize_window colorScheme`). Screenshot for the user.
- [ ] **Step 6: Commit** `api: branded email layout, Reply-To and mail:preview`

### Task 4: Restyle the existing emails

**Files:**
- Modify: all eight in `api/app/Notifications/` (`DomainStatusChanged`, `DomainLimitNotification`, `UsageLimitNotification`, `InvoiceIssued`, `InvoiceOverdue`, `PaymentReceived`, `PaymentFailed`, `WorkspaceInvitationNotification`), `api/app/Mail/TestEmail.php`, `api/app/Mail/PlatformEventMail.php`, `api/app/Console/Commands/PreviewMail.php`
- Create: `api/resources/views/mail/test.blade.php`, `api/resources/views/mail/platform-event.blade.php`
- Test: `api/tests/Feature/MailLayoutTest.php`

**Interfaces:**
- Consumes: `TrackrMailMessage::reason()`, `notifications::email` layout (Task 3).

- [ ] **Step 1: Write the failing test** `test_every_customer_email_uses_the_layout`: for each of the ten emails (built with factories, as `mail:preview` builds them), the rendered HTML contains `MailBranding::logoUrl()` and a non-empty reason line. Use a data provider listing the ten.
- [ ] **Step 2: Run it.** Expected: FAIL for all ten.
- [ ] **Step 3: Implement.** Switch each `toMail()` to `TrackrMailMessage` with a greeting (`Hi {first name},` when the notifiable is a `User`, else `Hello,`), tightened lines, the same facts, links and triggers, and a reason:
  - domain emails: `You're receiving this because you manage {container} on Trackr.`
  - usage/domain-limit emails: same as domain emails.
  - invoice/payment emails: `You're receiving this because you're a billing contact for {workspace}.`
  - invitation: `{inviter} invited this address. If you weren't expecting it, you can ignore this email.`
  - `PlatformEventMail`: `You're receiving this because this address is on an email alert channel in {workspace}.`
  - `TestEmail`: `An admin sent this from Trackr's settings to check email delivery.`
  - Invoice emails get a small summary table (invoice number, plan, period, amount, due date) using `<x-mail::table>`. The two Mailables render markdown views that use `<x-mail::message>`.
  Keep every existing subject unless it's unclear; existing tests that assert subjects must still pass. Add all ten to `mail:preview`.
- [ ] **Step 4: Run** the full API suite. Expected: PASS.
- [ ] **Step 5: Run** `mail:preview`, review all ten in the browser pane. Screenshot two (an invoice and a domain email).
- [ ] **Step 6: Commit** `api: existing emails on the Trackr layout`

### Task 5: Email verification (API)

**Files:**
- Create: `api/database/migrations/2026_12_13_110000_mark_existing_users_verified.php`, `api/app/Notifications/VerifyEmailNotification.php`, `api/app/Notifications/WelcomeNotification.php`, `api/app/Listeners/SendWelcomeEmail.php`
- Modify: `api/app/Models/User.php`, `api/config/fortify.php`, `api/app/Support/SettingsRegistry.php`, `api/app/Actions/Fortify/CreateNewUser.php`, `api/app/Http/Controllers/Api/InvitationController.php`, `api/app/Http/Controllers/Api/ContainerController.php`, `api/app/Http/Resources/UserResource.php`, `api/app/Http/Controllers/Admin/SettingsAdminController.php` (only if `signup` keys are whitelisted there), `api/app/Console/Commands/PreviewMail.php`
- Test: `api/tests/Feature/EmailVerificationTest.php` (new)

**Interfaces:**
- Consumes: `TrackrMailMessage` (Task 3).
- Produces:
  - Setting `signup.require_verification` (bool, default `false`).
  - `User implements MustVerifyEmail`; `User::needsVerification(): bool` = setting on and `! hasVerifiedEmail()`; `User::sendEmailVerificationNotification()` sends `VerifyEmailNotification`.
  - Verification URL: `{frontend_url}/verify-email?id={id}&hash={sha1(email)}&expires={ts}&signature={sig}`, where the query is taken from `URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [...])`. The Nuxt page (Task 7) calls `GET /auth/email/verify/{id}/{hash}?expires=&signature=`.
  - Resend: Fortify's `POST /auth/email/verification-notification` (throttled by Fortify).
  - `UserResource` adds `email_verified: bool` and `needs_verification: bool`.
  - Container create refused for unverified users: HTTP 403, JSON `{ "message": "Verify your email address to create containers.", "code": "email_unverified" }`.

- [ ] **Step 1: Write the failing tests** (in `EmailVerificationTest`, `Notification::fake()` unless stated)
  - `test_signup_while_switch_off_is_verified_and_gets_welcome`: register → user `email_verified_at` not null, `WelcomeNotification` sent, `VerifyEmailNotification` not sent.
  - `test_signup_while_switch_on_gets_verification_email`: set `signup.require_verification` true, register → unverified, `VerifyEmailNotification` sent with a URL starting `{frontend_url}/verify-email?id=`, no welcome yet; `/api/v1/me` → `user.needs_verification` true.
  - `test_verification_link_verifies_and_sends_welcome`: switch on, unverified user, `actingAs` → GET the signed API URL built from the notification → 204; user verified; `WelcomeNotification` sent once.
  - `test_tampered_verification_link_is_rejected`: altered signature → 403; user stays unverified.
  - `test_unverified_user_cannot_create_container`: switch on, unverified → container POST is 403 with `code` `email_unverified`; once verified → 201.
  - `test_existing_containers_keep_working_for_unverified_user`: unverified user can still `GET` and update their existing container.
  - `test_accepting_own_invitation_marks_verified`: switch on, unverified user accepts an invitation to their address → verified.
  - `test_existing_users_marked_verified_by_migration`: user with null `email_verified_at`, run the migration's `up()` → verified.
  - `test_registration_succeeds_when_mail_transport_fails`: no `Notification::fake()`; queue `sync` off (set `queue.default` to `database`), mail transport pointed at an unreachable host → register returns 201.
- [ ] **Step 2: Run** `--filter=EmailVerificationTest`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - Enable `Features::emailVerification()`. `User implements MustVerifyEmail`, plus `needsVerification()` and the `sendEmailVerificationNotification()` override.
  - `CreateNewUser`: when the switch is off, set `email_verified_at => now()` on create and, after the transaction, notify `WelcomeNotification`. When on, leave it null (Laravel's `Registered` listener sends the verification email).
  - `SendWelcomeEmail` listens to `Illuminate\Auth\Events\Verified` and sends `WelcomeNotification`.
  - `InvitationController::accept`: `markEmailAsVerified()` if not verified.
  - `ContainerController::store`: after `authorize`, refuse with the 403 above when `$request->user()->needsVerification()`.
  - Copy:
    - `VerifyEmailNotification`: subject `Verify your email address`, line `Confirm this is your email address to finish setting up your Trackr account.`, button `Verify email address`, line `The link expires in 60 minutes.`, reason `You're receiving this because this address was used to sign up for Trackr. If that wasn't you, ignore this email.`
    - `WelcomeNotification`: subject `Welcome to Trackr`. Three steps: create a container, paste your GTM config, connect your own domain. Button `Open Trackr` → `{frontend_url}/app`. Line pointing to the support email. Reason `You're receiving this because you just created a Trackr account.`
  - Add both to `mail:preview`.
- [ ] **Step 4: Run** the full API suite. Expected: PASS (existing tests create users via factory; make the factory produce verified users if it doesn't already).
- [ ] **Step 5: Commit** `api: email verification behind signup.require_verification, welcome email`

### Task 6: Password reset, email change and security alerts (API)

**Files:**
- Create: `api/app/Notifications/ResetPasswordNotification.php`, `api/app/Notifications/SecurityAlert.php`, `api/app/Listeners/SendSecurityAlert.php`, `api/app/Support/EmailChange.php`
- Modify: `api/app/Models/User.php`, `api/app/Providers/AppServiceProvider.php` (remove `ResetPassword::createUrlUsing`), `api/app/Actions/Fortify/UpdateUserProfileInformation.php`, `api/app/Actions/Fortify/UpdateUserPassword.php`, `api/app/Http/Controllers/Admin/UserAdminController.php`, `api/app/Console/Commands/PreviewMail.php`
- Test: `api/tests/Feature/SecurityEmailsTest.php` (new)

**Interfaces:**
- Consumes: `User::needsVerification()`, setting `signup.require_verification` (Task 5).
- Produces:
  - `User::sendPasswordResetNotification($token)` sends `ResetPasswordNotification`. The link stays `{frontend_url}/reset-password?token=…&email=…`.
  - `SecurityAlert::__construct(string $kind)` with kind `password_changed` | `email_changed` | `two_factor_enabled` | `two_factor_disabled`.
  - `App\Support\EmailChange::apply(User $user, string $newEmail): void` is shared by the profile action and the admin controller. It notifies `SecurityAlert('email_changed')` to the old address via `Notification::route('mail', $old)`. If the switch is on, it nulls `email_verified_at` and sends verification. If it's off, the user stays verified.

- [ ] **Step 1: Write the failing tests**
  - `test_password_reset_email_is_branded_and_links_to_frontend`: `POST /auth/forgot-password` → `ResetPasswordNotification` sent; its mail action URL starts with `{frontend_url}/reset-password?token=`.
  - `test_changing_password_sends_alert`: `PUT /auth/user/password` → `SecurityAlert` kind `password_changed` to the user.
  - `test_password_reset_via_link_sends_alert`: complete `POST /auth/reset-password` → `password_changed` alert.
  - `test_two_factor_confirm_and_disable_send_alerts`: confirm 2FA → `two_factor_enabled`; `DELETE /auth/user/two-factor-authentication` → `two_factor_disabled`.
  - `test_email_change_with_switch_off_stays_verified`: switch off, `PUT /auth/user/profile-information` with a new email → still verified, can create a container, old address got `email_changed`.
  - `test_email_change_with_switch_on_requires_verification`: switch on → unverified, `VerifyEmailNotification` sent to the new address, `email_changed` to the old one.
  - `test_admin_email_change_follows_the_switch`: same two cases through the admin user update endpoint.
- [ ] **Step 2: Run** `--filter=SecurityEmailsTest`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - `SendSecurityAlert` listens to `Illuminate\Auth\Events\PasswordReset`, `Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed` and `Laravel\Fortify\Events\TwoFactorAuthenticationDisabled`. `UpdateUserPassword` notifies `password_changed` directly.
  - `SecurityAlert` copy. Each one ends with the line `If this wasn't you, reset your password now and contact {support email}.` and a button `Reset password` → `{frontend_url}/forgot-password`.
    - `password_changed`: subject `Your Trackr password was changed`.
    - `email_changed`: subject `Your Trackr email address was changed`. The body names the new address.
    - `two_factor_enabled`: subject `Two-factor authentication is on`.
    - `two_factor_disabled`: subject `Two-factor authentication was turned off`.
  - `ResetPasswordNotification`:
    - subject `Reset your Trackr password`
    - button `Reset password`
    - line `The link expires in 60 minutes.`
    - reason `You're receiving this because someone asked to reset the password for this account. If it wasn't you, you can ignore this email.`
  - Add all to `mail:preview`.
- [ ] **Step 4: Run** the full API suite. Expected: PASS.
- [ ] **Step 5: Commit** `api: branded password reset and security alerts; email change follows the verification switch`

### Task 7: Verification in the web app

**Files:**
- Create: `web/app/pages/verify-email.vue`
- Modify: `web/app/utils/types.ts` (`User.email_verified`, `User.needs_verification`), `web/app/layouts/dashboard.vue` (banner), `web/app/pages/app/containers/new.vue` (and any "New container" button), `web/app/pages/admin/settings.vue` (switch on the Sign-up card)

**Interfaces:**
- Consumes: the verification URL format, `POST /auth/email/verification-notification`, `UserResource` fields, the 403 `code: email_unverified` (Task 5); the auth store's `refresh` of `/api/v1/me` (`web/app/stores/auth.ts`).

- [ ] **Step 1: Implement `verify-email.vue`.** It uses the `auth` layout. If signed out, it goes to `/login?redirect=<this full URL>`; check that login honours `redirect`, and add that if it doesn't. If signed in, it calls `GET /auth/email/verify/{id}/{hash}?expires=&signature=`, then shows one of these states:
  - success: `Your email is verified.` with a button `Go to your dashboard`, and the auth store refreshed
  - 403 when `id` isn't the signed-in user: `This link was sent to a different account. Sign out and sign in with the address it was sent to.`
  - 403 for a bad or expired signature: `This link has expired.` with a button `Send a new link`
  - already verified: treated as success
- [ ] **Step 2: Add the banner** to `dashboard.vue` `#banners` when `auth.user?.needs_verification`. Text: `Check your inbox to verify {email}. You can create containers once it's verified.` Button `Resend email`, which shows a toast `Verification email sent.` on success and a toast with the server's message on 429.
- [ ] **Step 3: Container creation.** When `needs_verification`, disable the create button on `new.vue` with the same explanation, and show the 403 message if the API returns it anyway.
- [ ] **Step 4: Admin switch.** On the Sign-up card, add the checkbox `Require email verification for new sign-ups`, with the hint `Turn on only after a test email reaches a Gmail inbox. Existing users stay verified.` It saves with the existing `save('signup', …)` payload.
- [ ] **Step 5: Run** `npm run test:unit` and `npx nuxi typecheck` (or the project's typecheck script). Expected: PASS.
- [ ] **Step 6: Check in the browser** (restart the queue worker; local mail goes to the log). Turn the switch on and register a new user, then check:
  1. The banner shows and creating a container is blocked.
  2. Opening the verification link from `storage/logs/laravel.log` verifies the account and the banner goes away.
  3. A tampered link shows the expired state.
  4. The link opened while signed out goes through login and then completes.
  5. The admin switch saves.
  Take screenshots of the banner and the success page.
- [ ] **Step 7: Commit** `web: verify-email page, verification banner, admin switch`

### Task 8: "Plan ends in 3 days" and "Moved to Free"

**Files:**
- Create: `api/database/migrations/2026_12_13_120000_add_plan_ending_notified_for_to_containers.php`, `api/app/Services/Billing/PlanNotices.php`, `api/app/Notifications/PlanEndingSoon.php`, `api/app/Notifications/MovedToFree.php`, `api/app/Console/Commands/NotifyEndingPlans.php`
- Modify: `api/app/Models/Workspace.php` (`billingContacts()`), `api/app/Services/Payments/LocalBilling.php` (`billingContacts` delegates; `end()` hook), `api/app/Console/Commands/ExpireComps.php`, `api/app/Services/Billing/SubscriptionMapper.php` (`end()` hook), `api/routes/console.php`, `api/app/Console/Commands/PreviewMail.php`
- Test: `api/tests/Feature/Billing/PlanNoticesTest.php` (new)

**Interfaces:**
- Produces:
  - `containers.plan_ending_notified_for` (nullable datetime).
  - `Workspace::billingContacts(): Collection<User>`, which returns members with role `owner` or `billing`.
  - `PlanNotices::endingSoon(Container $c, CarbonInterface $endsAt, string $source): bool`, where `$source` is `comp` | `cancelled`. It sends only if `plan_ending_notified_for` ≠ `$endsAt`, then stores `$endsAt`, and returns whether it sent.
  - `PlanNotices::movedToFree(Container $c, string $reason): void`, where `$reason` is `comp_expired` | `unpaid` | `subscription_ended`. It clears `plan_ending_notified_for`.
  - Command `plans:notify-ending`, scheduled `->hourly()->withoutOverlapping()`.

- [ ] **Step 1: Write the failing tests** (`Notification::fake()`)
  - `test_comp_ending_within_three_days_notifies_billing_contacts_once`: comp until now+2d; run the command twice → one `PlanEndingSoon` to the owner and the billing member, none to a `member` role.
  - `test_comp_end_date_changed_notifies_again`: after a notice, move `comped_until` to a new date within 3d and run → a second notice.
  - `test_comp_ending_later_than_three_days_is_ignored`: comp until now+5d → none.
  - `test_local_subscription_cancelling_at_period_end_notifies`: `GatewaySubscription` live, `cancel_at_period_end` true, `current_period_end` now+1d → notice.
  - `test_paddle_subscription_cancelling_notifies`: Paddle `Subscription` for `container:{id}`, live status, `ends_at` now+2d → notice.
  - `test_comped_and_cancelling_container_gets_one_notice`: both sources ending within 3d → one notice.
  - `test_expired_comp_sends_moved_to_free`: run `billing:expire-comps` on an expired comp → `MovedToFree` with reason `comp_expired`.
  - `test_unpaid_local_subscription_end_sends_moved_to_free`: `LocalBilling::end($sub, 'ended', 'unpaid after grace')` on a live sub → reason `unpaid`. `'canceled'` → `subscription_ended`. `'container deleted'` on a trashed container → no email.
  - `test_paddle_end_sends_moved_to_free`: `SubscriptionMapper` applies a `canceled` subscription → `subscription_ended`; `paused` (not by suspension) → `unpaid`; re-applying the same ended subscription → no second email.
- [ ] **Step 2: Run** `--filter=PlanNoticesTest`. Expected: FAIL.
- [ ] **Step 3: Implement**
  - `NotifyEndingPlans` collects, per container, the earliest end within `now()…now()->addDays(3)` from three places: `comped_until`, a live `GatewaySubscription` with `cancel_at_period_end` (`current_period_end`), and a live Paddle `Subscription` with a future `ends_at`. It calls `endingSoon` once per container.
  - Hooks: `ExpireComps` calls `movedToFree(…, 'comp_expired')` before the limit checks. `LocalBilling::end` calls it after the transaction, only when it assigned Free; `'ended'` maps to `unpaid` and anything else to `subscription_ended`. `SubscriptionMapper::end` calls it only past its idempotency return; `paused` maps to `unpaid`.
  - `PlanEndingSoon` copy:
    - subject `{container}: your {plan} plan ends on {date}`
    - comp: `Your complimentary {plan} plan for {container} ends on {date}.`
    - cancelled: `Your {plan} plan for {container} was cancelled and ends on {date}.`
    - then: `After that, {container} moves to the Free plan: {free request limit} requests a month and {free domain limit} custom domain(s). Anything over those limits will pause.`
    - button `Keep {plan}` → `{frontend_url}/app/billing`
    - billing reason line, as in Task 4
  - `MovedToFree` copy:
    - subject `{container} is now on the Free plan`
    - one line per reason:
      - `comp_expired`: `Your complimentary plan ended.`
      - `unpaid`: `We didn't receive payment in time.`
      - `subscription_ended`: `Your subscription ended.`
    - the Free limits line
    - `Separate emails about domain or usage limits may also arrive.`
    - button `Upgrade again` → `{frontend_url}/app/billing`
  - Free limits come from `Plan::default()`. Add both emails to `mail:preview`.
- [ ] **Step 4: Run** the full API suite. Expected: PASS.
- [ ] **Step 5: Commit** `api: plan ending and moved-to-Free emails`

### Task 9: Production mail setup and launch (operations)

No code. Each step needs the person named.

- [ ] **Step 1 (Claude, read-only):** over SSH, find the Stalwart version and how its management API or CLI creates a domain, an account and a DKIM key. Use the container's own docs and `--help`, and don't read `/opt/fastsheba-mail/etc/config.json`, which holds secrets. Write a bash script in the scratchpad that:
  1. asks with `read -s` for the Stalwart admin password, then for the `no-reply@trackr.bd` password, then for the `support@trackr.bd` password (each asked twice and compared)
  2. creates domain `trackr.bd` and both accounts (`no-reply` with display name `Trackr`, `support` with display name `Trackr Support`)
  3. generates the DKIM key for `trackr.bd`
  4. prints the DNS records Stalwart wants, and never prints a password
- [ ] **Step 2 (user, in their own terminal):** confirm the fastsheba owner agrees. Then Claude runs the script with `run_in_terminal`, as `ssh … 'bash -s' < script`, in the user's terminal tab, and the user types the passwords at the prompts. Claude reads back only the printed DNS records.
- [ ] **Step 3 (Claude, after the user OKs these exact records):** add the Cloudflare DNS records for `trackr.bd`:
  - MX `@` → `mail.fastsheba.com.bd`, priority 10
  - TXT `@` → `v=spf1 ip4:187.126.126.240 -all`
  - the DKIM TXT from Stalwart
  - TXT `_dmarc` → `v=DMARC1; p=none; rua=mailto:support@trackr.bd`

  Then send a test email from an outside address to `support@trackr.bd`, and have the user confirm it arrived in webmail or IMAP (`mail.fastsheba.com.bd:993`).
- [ ] **Step 4:** deploy the branch to the VPS following the memory notes: build the web image elsewhere, run the migrations, restart the queue worker.
- [ ] **Step 5 (user):** in Admin → Settings → Email, enter:
  - host `mail.fastsheba.com.bd`, port `465`, encryption `SSL`
  - the `no-reply@trackr.bd` login
  - From `no-reply@trackr.bd`, From name `Trackr`

  Also set the support email to `support@trackr.bd`, plus the legal name and address.
- [ ] **Step 6:** send the test email to a Gmail address and an Outlook address the user owns. Check it lands in the inbox and that "Show original" reports SPF, DKIM and DMARC `PASS`. If the API container can't reach `:465`, add `extra_hosts: ["mail.fastsheba.com.bd:host-gateway"]` to the API service in Trackr's own compose file, redeploy and retry.
- [ ] **Step 7 (user decides):** turn on `Require email verification for new sign-ups`. Register a throwaway account to confirm the whole flow on production.
- [ ] **Step 8:** after a few clean weeks, offer to tighten DMARC to `p=quarantine`.
