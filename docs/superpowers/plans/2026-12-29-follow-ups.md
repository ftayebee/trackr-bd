# Follow-ups Inside the App Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** trackr.bd itself decides who gets which follow-up email or SMS, sends each once and logs it, with the unsubscribe page, DNS recheck, bounce handling, offers box and phone number the brief asked for.

**Architecture:** Each message is a rule class in `api/app/Services/FollowUps/Rules` that yields `Due` items. `FollowUpRunner` (hourly command `followups:run`) filters them by consent, claims a row in `followup_sends` (unique, so a message can't go twice) and sends through a `followups` mailer (Resend SMTP) or `SmsSender` (SMSFlow BD). Texts live in `api/lang/{en,bn}/followups.php`.

**Tech Stack:** Laravel 13 / PHP 8.5, PHPUnit on MariaDB (`trackr_test`), Fortify, Sanctum; Nuxt 4 / Vue 3 / Pinia, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-29-follow-ups-design.md`

## Global Constraints

- No new composer or npm packages.
- API code follows `api/CLAUDE.md`: `php artisan make:*` for new files, typed signatures, PHPDoc over comments, `vendor/bin/pint --dirty --format agent` before each commit, tests with `php artisan test --compact <file>`.
- Tests extend `Tests\TestCase` (seeds the catalog, `Http::preventStrayRequests()`, helpers `userWithWorkspace()`, `makeContainer()`, `platformAdmin()`, `fakeDns()`).
- Follow-ups are off by default (`followups.enabled` false) and test mode is on by default (`followups.test_mode` true).
- A step is sent only within 48 hours of the moment it became due.
- Timings: unverified 1/3/7 days (SMS on day 3), no container 1/4, awaiting config 1/3, away 3 days once, data stopped 48 hours.
- Phone numbers: Bangladeshi mobiles only, stored as `+8801XXXXXXXXX`. Codes: 6 digits, 10 minutes, 5 tries. Limits: 1 a minute and 5 a day per user, 3 a day per number, 10 a day per IP.
- Checkbox copy, exact: `অফার ও নতুন ফিচারের খবর ইমেইলে পেতে চাই` / `Email me offers and new features`; `জরুরি বিষয়ে SMS পেতে চাই` / `Send me SMS about urgent issues`.
- Keys come from env only: `FOLLOWUP_MAIL_*`, `RESEND_WEBHOOK_SECRET`, `SMSFLOW_API_KEY`. Never in the repo, a log line or a response.
- Commit after each task on branch `feat-followups`, message ending `Co-Authored-By: Claude Fable 5.2 <noreply@anthropic.com>`.

## Review Focus

1. A user who owns two workspaces qualifies for an account message through both: they get it once. (Task 8)
2. The switch is turned on weeks after sign-ups happened: nobody gets a day-1 message that is more than 48 hours late. (Task 8)
3. Test mode is on and the test address is empty: nothing is sent and nothing is logged as sent. (Task 8)
4. The SMS provider returns an error: the send row is released, so the next hourly run tries again. (Task 8)
5. A phone number typed as `01712-345678`, `8801712345678` or `+880 1712 345678` is stored as `+8801712345678`; `017123` is refused. (Task 3)

---

### Task 1: Contact facts on the user

**Files:**
- Create: `api/database/migrations/2026_12_29_100000_add_follow_up_columns_to_users.php`, `api/app/Http/Middleware/TrackLastSeen.php`, `api/app/Http/Controllers/Api/PreferencesController.php`
- Modify: `api/app/Models/User.php`, `api/app/Http/Resources/UserResource.php`, `api/bootstrap/app.php` (alias `seen`), `api/routes/api.php`, `api/app/Support/EmailChange.php`
- Test: `api/tests/Feature/FollowUps/ContactFactsTest.php`

**Interfaces:**
- Produces: `users` columns `locale` (string 2, null), `last_seen_at`, `unsubscribed_at`, `email_bounced_at`, `marketing_opt_in_at`, `sms_opt_in_at`, `phone` (string 16, null, unique), `phone_verified_at` (all nullable timestamps unless noted, cast to datetime).
- Produces on `User`: `followUpLocale(): string` (`'en'` only when `locale === 'en'`, else `'bn'`), `canReceiveSms(): bool` (`phone` and `sms_opt_in_at` both set).
- Produces in `UserResource`: `locale`, `phone`, `sms_opt_in`, `marketing_opt_in`, `unsubscribed` (booleans from the timestamps).
- Produces: `PATCH /api/v1/me/preferences` accepting any of `locale` (`bn`|`en`), `marketing_opt_in`, `sms_opt_in`, `unsubscribed` (booleans); a boolean sets or clears its timestamp; returns `{user: UserResource}`.
- Produces: middleware alias `seen` on the `auth:sanctum` group in `routes/api.php`; writes `last_seen_at` with `saveQuietly` only when it is null or older than 5 minutes.

- [ ] **Step 1: Write failing tests**

```php
public function test_opening_the_dashboard_records_last_seen_at_most_every_five_minutes(): void
// actingAs user; GET /api/v1/me -> last_seen_at set; travel 2 min, GET again -> unchanged; travel 6 min -> updated
public function test_preferences_set_and_clear_the_consent_dates(): void
// PATCH {marketing_opt_in:true, sms_opt_in:true, locale:'en'} -> user.marketing_opt_in true, timestamps set, locale en
// PATCH {marketing_opt_in:false} -> marketing_opt_in_at null; PATCH {locale:'fr'} -> 422
public function test_language_defaults_to_bangla(): void
// User::factory()->create()->followUpLocale() === 'bn'; locale 'en' -> 'en'
public function test_changing_the_email_clears_the_bounce(): void
// user with email_bounced_at; EmailChange::apply($user, 'new@example.com') -> email_bounced_at null
```

- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/FollowUps/ContactFactsTest.php` — expect FAIL (missing columns).
- [ ] **Step 3: Implement** the migration, casts, methods, middleware, controller, route, and the `EmailChange` line.
- [ ] **Step 4: Run the test file** — expect PASS. Run `php artisan test --compact tests/Feature/AuthTest.php tests/Feature/SecurityEmailsTest.php` — expect PASS.
- [ ] **Step 5: Pint, commit** `feat(followups): contact facts on the user`.

### Task 2: SMS sender

**Files:**
- Create: `api/app/Services/Sms/SmsSender.php` (interface), `SmsFlowSender.php`, `LogSmsSender.php`, `SmsFailed.php` (exception)
- Modify: `api/config/services.php` (`smsflow.key` from `SMSFLOW_API_KEY`, `smsflow.url` default `https://smsflow.bd/api/v1/sms/send`), `api/app/Providers/AppServiceProvider.php` (bind `SmsSender`: `SmsFlowSender` when a key is set, else `LogSmsSender`), `deploy/.env.api.example`
- Test: `api/tests/Feature/FollowUps/SmsSenderTest.php`

**Interfaces:**
- Produces: `SmsSender::send(string $to, string $message, string $idempotencyKey): void`, throwing `SmsFailed` on a non-2xx answer or a connection error.
- `SmsFlowSender` request: `POST` to `services.smsflow.url`, headers `Authorization: Bearer <key>`, `Idempotency-Key: <key>`, JSON `{"to","message","type":"transactional"}`, 10-second timeout.
- `LogSmsSender` writes `Log::info('SMS not sent (no SMSFLOW_API_KEY)', ['to' => …, 'message' => …])`.

- [ ] **Step 1: Write failing tests**

```php
public function test_it_posts_the_message_with_the_key_and_idempotency_header(): void
// config key 'sk_test'; Http::fake(['smsflow.bd/*' => Http::response(['ok' => true])]);
// send('+8801712345678', 'Hi', 'k-1'); Http::assertSent: url, Bearer sk_test, Idempotency-Key k-1, body to/message/type transactional
public function test_an_error_answer_throws(): void   // 500 -> expectException(SmsFailed::class)
public function test_without_a_key_nothing_is_sent(): void  // app(SmsSender::class) instanceof LogSmsSender; Http::assertNothingSent()
```

- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** — PASS. **Step 5: Pint, commit** `feat(followups): SMSFlow BD sender`.

### Task 3: Phone number with code check

**Files:**
- Create: `api/database/migrations/2026_12_29_100100_create_phone_verifications_table.php`, `api/app/Support/PhoneNumber.php`, `api/app/Services/PhoneVerifier.php`, `api/app/Http/Controllers/Api/PhoneController.php`
- Modify: `api/routes/api.php`, `api/app/Http/Resources/UserResource.php` (`phone_pending`)
- Test: `api/tests/Feature/FollowUps/PhoneVerificationTest.php`, `api/tests/Unit/PhoneNumberTest.php`

**Interfaces:**
- Consumes: `SmsSender` (Task 2), `users.phone`, `phone_verified_at` (Task 1).
- Produces: `PhoneNumber::normalize(string $input): ?string` — strips spaces, dashes and brackets; accepts `01XXXXXXXXX`, `8801XXXXXXXXX`, `+8801XXXXXXXXX` where the digit after `01` is 3–9; returns `+8801XXXXXXXXX` or null.
- Produces table `phone_verifications`: `user_id` (unique, cascade), `phone`, `code_hash`, `attempts` (default 0), `expires_at`, timestamps.
- Produces: `PhoneVerifier::request(User $user, string $phone, ?string $ip): void` — throws `ValidationException` on a bad number or one confirmed on another account, `ThrottleRequestsException` (429) on a limit; stores a hashed 6-digit code valid 10 minutes; sends `Your Trackr BD code is {code}` with idempotency key `phone-check-{userId}-{n}`.
- Produces: `PhoneVerifier::confirm(User $user, string $code): bool` — on success sets `phone`, `phone_verified_at`, deletes the row; a wrong code adds an attempt; the fifth wrong code deletes the row.
- Produces routes (auth, `seen`): `POST /api/v1/me/phone` `{phone}` → 202 `{data:{phone_pending}}`; `POST /api/v1/me/phone/confirm` `{code}` → `{user}` or 422; `DELETE /api/v1/me/phone` → clears `phone`, `phone_verified_at` and any pending row.
- Rate limiter keys (`RateLimiter`): `phone-code:user-minute:{id}` 1/60s, `phone-code:user-day:{id}` 5/86400s, `phone-code:number:{phone}` 3/86400s, `phone-code:ip:{ip}` 10/86400s.

- [ ] **Step 1: Write failing tests**

```php
// Unit: normalize('01712-345678'), ('8801712345678'), ('+880 1712 345678') === '+8801712345678'; ('017123'), ('+14155550100'), ('01212345678') === null
public function test_a_confirmed_code_saves_the_number(): void
// fake SmsSender (bind a spy); POST me/phone {phone:'01712345678'} -> 202, user.phone null, phone_pending '+8801712345678'
// read the code from the spy's message; POST confirm -> user.phone '+8801712345678'
public function test_a_wrong_code_does_not_save_and_five_wrong_codes_cancel_it(): void
public function test_an_expired_code_is_refused(): void             // travel 11 minutes
public function test_a_second_request_within_a_minute_is_blocked(): void   // 429, spy called once
public function test_a_number_gets_at_most_three_codes_a_day(): void       // three users, same number; 4th -> 429
public function test_a_number_confirmed_elsewhere_is_refused(): void       // 422 on phone
public function test_removing_the_number_clears_it(): void
```

- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** — PASS. **Step 5: Pint, commit** `feat(followups): phone number with code check`.

### Task 4: Sign-up boxes and optional number

**Files:**
- Modify: `api/app/Actions/Fortify/CreateNewUser.php`
- Test: `api/tests/Feature/FollowUps/SignupConsentTest.php`

**Interfaces:**
- Consumes: `PhoneVerifier::request()` (Task 3), `PhoneNumber::normalize()`.
- Produces: `/auth/register` accepts optional `marketing_opt_in` (boolean), `sms_opt_in` (boolean), `phone` (string). A ticked box sets its timestamp. A phone that does not normalize is a 422 on `phone`. A valid phone requests a code after the account is created; a throttle or SMS failure there is swallowed (the account still exists, the user retries on the Account page).

- [ ] **Step 1: Write failing tests**

```php
public function test_boxes_are_off_unless_ticked(): void          // register without them -> both timestamps null
public function test_ticked_boxes_are_saved_with_their_date(): void
public function test_a_number_given_at_signup_waits_for_its_code(): void  // phone null, phone_verifications row exists, spy sent one SMS
public function test_a_bad_number_stops_signup(): void            // 422 errors.phone, no user created
public function test_an_sms_failure_does_not_stop_signup(): void  // SmsSender throws SmsFailed -> 201
```

- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run this file and `tests/Feature/AuthTest.php tests/Feature/EmailVerificationTest.php tests/Feature/IntendedPlanTest.php`** — PASS. **Step 5: Pint, commit** `feat(followups): offers and SMS boxes at sign-up`.

### Task 5: Unsubscribe (API)

**Files:**
- Create: `api/app/Support/UnsubscribeToken.php`, `api/app/Http/Controllers/Api/UnsubscribeController.php`
- Modify: `api/routes/api.php`, `api/app/Models/User.php`
- Test: `api/tests/Feature/FollowUps/UnsubscribeTest.php`

**Interfaces:**
- Produces: `UnsubscribeToken::for(User $user): string` = `base64url(id) . '.' . base64url(hmac_sha256("unsubscribe|{id}", app key))`; `UnsubscribeToken::user(?string $token): ?User` (constant-time compare; null for anything else). No expiry.
- Produces: `User::unsubscribeUrl(): string` = `{platform.frontend_url}/unsubscribe?t={token}`.
- Produces (public, `throttle:30,1`): `GET /api/v1/unsubscribe?t=` → `{data:{email: masked like r***@example.com, unsubscribed, sms: canReceiveSms()}}`, changes nothing; `POST /api/v1/unsubscribe?t=` → sets `unsubscribed_at` if empty; when the body has `sms: false` also clears `sms_opt_in_at`; answers `{data:{…same shape}}`. A bad token is 404 on both.

- [ ] **Step 1: Write failing tests**

```php
public function test_opening_the_link_changes_nothing(): void                 // GET -> 200, unsubscribed_at still null
public function test_a_plain_post_unsubscribes_while_signed_out(): void       // post() with no session, form body List-Unsubscribe=One-Click
public function test_sms_can_be_turned_off_too(): void
public function test_a_changed_token_is_refused(): void                       // flip a character -> 404 on GET and POST, user unchanged
public function test_the_token_of_one_user_never_resolves_another(): void
```

- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** — PASS. **Step 5: Pint, commit** `feat(followups): signed unsubscribe link`.

### Task 6: Hourly DNS recheck

**Files:**
- Create: `api/database/migrations/2026_12_29_100200_add_health_columns_to_domains.php`, `api/app/Services/DomainHealth.php`, `api/app/Jobs/RecheckDomainJob.php`, `api/app/Console/Commands/RecheckActiveDomains.php`
- Modify: `api/app/Services/DomainVerifier.php` (public `observe()`), `api/app/Models/Domain.php` (casts), `api/routes/console.php`
- Test: `api/tests/Feature/FollowUps/DomainRecheckTest.php`

**Interfaces:**
- Produces: `domains` columns `failing_since`, `health_failed_at`, `health_checked_at` (nullable timestamps).
- Produces: `DomainVerifier::observe(Domain $domain): array` — `array<string, string>` resolver name → verdict (`match|mismatch|proxied|missing|error`), reusing the private `checkWith`, storing nothing.
- Produces: `DomainHealth::check(Domain $domain, ?CarbonInterface $now = null): void` for an active custom domain. With the verdicts of the resolvers that answered (not `error`): none answered, or any `proxied` → only `health_checked_at`. Any `match` → clear `health_failed_at` and `failing_since`. Otherwise failed: first time set `health_failed_at`; when `health_failed_at` was already set, `failing_since ??= health_failed_at`. Saved with `saveQuietly`; `status` never changes.
- Produces: command `domains:recheck-active` queuing `RecheckDomainJob` (queue `dns`, unique per domain) for every `kind = custom`, `status = active` domain; scheduled `hourly()->withoutOverlapping()`.

- [ ] **Step 1: Write failing tests** (active custom domain `sst.shop.com` → `eu.trk.example.io`, `fakeDns()`)

```php
public function test_a_healthy_domain_stays_clear(): void
public function test_two_failed_checks_in_a_row_set_failing_since_to_the_first_failure(): void
// zone empty; check at T -> failing_since null, health_failed_at T; check at T+1h -> failing_since == T; status still active
public function test_restoring_the_record_clears_it(): void
public function test_one_failure_then_a_good_check_never_marks_it(): void
public function test_resolvers_that_do_not_answer_change_nothing(): void      // Http 500 from both
public function test_a_proxied_answer_changes_nothing(): void                 // A record inside platform.cloudflare_ipv4_ranges
public function test_the_command_queues_only_active_custom_domains(): void    // Queue::fake(); builtin, pending and active custom -> one job
```

- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run this file and `tests/Feature/DomainVerificationTest.php`** — PASS. **Step 5: Pint, commit** `feat(followups): hourly DNS recheck of active domains`.

### Task 7: Bounce webhook

**Files:**
- Create: `api/app/Http/Controllers/ResendWebhookController.php`
- Modify: `api/bootstrap/app.php` (route `POST resend/webhook`, name `resend.webhook`, beside the Stripe one), `api/config/services.php` (`resend.webhook_secret` from `RESEND_WEBHOOK_SECRET`), `deploy/.env.api.example`
- Test: `api/tests/Feature/FollowUps/ResendWebhookTest.php`

**Interfaces:**
- Consumes: `users.email_bounced_at`, `unsubscribed_at`.
- Signature (Svix, as Resend documents; check `resend.com/docs` "Verify webhooks requests" before coding): headers `svix-id`, `svix-timestamp`, `svix-signature`. Expected = base64(HMAC-SHA256(key, "{id}.{timestamp}.{raw body}")) where key = base64-decode of the secret after its `whsec_` prefix. The header holds space-separated `v1,<sig>` entries; any match passes. Timestamp more than 5 minutes off, a missing header, a missing secret or no match → 401.
- Events: `email.bounced` with `data.bounce.type` not `Transient`/`Temporary` (missing counts as permanent) → `email_bounced_at = now()` for every user whose email equals a `data.to` address, case-insensitive. `email.complained` → `unsubscribed_at = now()` if empty. Anything else → 200, no change.

- [ ] **Step 1: Write failing tests** (helper `signed(array $payload): TestResponse` building the three headers from `config('services.resend.webhook_secret')`)

```php
public function test_a_permanent_bounce_marks_the_address(): void      // to: ['RAHIM@example.com'], user rahim@example.com
public function test_a_temporary_bounce_is_ignored(): void
public function test_a_complaint_unsubscribes(): void
public function test_a_bad_signature_is_refused(): void                // 401, user unchanged
public function test_an_old_timestamp_is_refused(): void               // 10 minutes old -> 401
public function test_without_a_secret_everything_is_refused(): void
```

- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** — PASS. **Step 5: Pint, commit** `feat(followups): Resend bounce and complaint webhook`.

### Task 8: Follow-up engine and the first message

**Files:**
- Create: `api/database/migrations/2026_12_29_100300_create_followup_sends_table.php`, `api/app/Models/FollowUpSend.php`, `api/app/Services/FollowUps/Due.php`, `FollowUpRule.php`, `Steps.php`, `Owners.php`, `FollowUpRunner.php`, `Rules/EmailUnverified.php`, `api/app/Notifications/FollowUpMail.php`, `api/app/Console/Commands/RunFollowUps.php`, `api/lang/en/followups.php`, `api/lang/bn/followups.php`
- Modify: `api/app/Support/SettingsRegistry.php`, `api/config/mail.php` (mailer `followups`), `api/routes/console.php`, `deploy/.env.api.example`
- Test: `api/tests/Feature/FollowUps/FollowUpRunnerTest.php`, `EmailUnverifiedRuleTest.php`, `FollowUpMailTest.php`

**Interfaces:**
- Consumes: Tasks 1, 2, 5.
- Settings: `followups.enabled` bool false; `followups.test_mode` bool true; `followups.test_email` string (email rule); `followups.test_phone` string (regex `/^\+8801[3-9][0-9]{8}$/`).
- Table `followup_sends`: `user_id` (cascade), `key` (40), `scope` (80, default `''`), `channel` (8), `test` (bool), `sent_at`; unique `[user_id, key, scope, channel, test]`.
- `final class Due { __construct(public readonly User $user, public readonly string $key, public readonly string $scope = '', public readonly array $channels = ['email'], public readonly array $params = [], public readonly bool $urgent = false) }`.
- `interface FollowUpRule { /** @return iterable<Due> */ public function due(CarbonInterface $now): iterable; }`
- `Steps::due(CarbonInterface $since, array $days, CarbonInterface $now): ?int` — the largest day `d` with `since + d days <= now < since + d days + 48 hours`, else null. `Steps::within(CarbonInterface $since, CarbonInterface $now): bool` — `since <= now < since + 48 hours`.
- `Owners::query(): Builder` — users owning at least one non-deleted workspace, `is_admin` false, `disabled_at` null.
- `FollowUpRunner::RULES` — list of rule classes, in table order. `run(?CarbonInterface $now = null, bool $dryRun = false): array` returns rows `['email','key','scope','channel','outcome']`, outcome one of `sent`, `would send`, `already sent`, `no consent`, `no test target`, `failed`. Not enabled and not a dry run → `[]`.
  - Per channel: email needs `email_bounced_at` null and (`urgent` or `unsubscribed_at` null); sms needs `canReceiveSms()`.
  - Test mode: target is `followups.test_email` / `followups.test_phone`; empty → `no test target`, nothing logged.
  - Claim with `insertOrIgnore`; 0 rows → `already sent`. Then send. An SMS `SmsFailed` deletes the claimed row and reports `failed`.
  - SMS text: `trans("followups.{key}.sms", params, locale)`; idempotency key `followup-{row id}`.
- `FollowUpMail(User $user, string $key, array $params = [])`: queued, `RetriesMail`; reads `subject`, `lines` (array), `action`, `reason` under `followups.{key}` in `$user->followUpLocale()`, greeting `followups.greeting` (`Hi :name,` / `হ্যালো :name,`); action URL `$params['url']`; a last line from `followups.unsubscribe` linking `$user->unsubscribeUrl()`; headers `List-Unsubscribe: <url>` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click`; `->mailer('followups')` when `config('mail.mailers.followups.host')` is set. Built from `$this->user`, never the notifiable (test mode sends it to a bare address).
- Mailer `followups`: smtp, `FOLLOWUP_MAIL_HOST` (no default), `FOLLOWUP_MAIL_PORT` 465, `FOLLOWUP_MAIL_USERNAME` `resend`, `FOLLOWUP_MAIL_PASSWORD`, scheme `smtps`.
- `Rules\EmailUnverified`: only while `signup.require_verification` is on; owners with `email_verified_at` null; `Steps::due(created_at, [1,3,7])`; key `unverified_{d}`; channels `['email']`, plus `'sms'` on day 3; params `url` = frontend `/app`.
- Command `followups:run {--dry-run}` prints the rows as a table; scheduled `hourly()->withoutOverlapping()`.
- Lang keys this task adds in both files: `greeting`, `unsubscribe`, `unverified_1`, `unverified_3` (with `sms`), `unverified_7`.

- [ ] **Step 1: Write failing tests**

```php
// FollowUpRunnerTest (a stub rule bound into the runner yields chosen Due items; Notification::fake(); SmsSender spy)
public function test_nothing_runs_while_the_switch_is_off(): void
public function test_a_due_message_is_sent_once(): void                        // run twice -> one notification, second outcome 'already sent'
public function test_an_owner_of_two_workspaces_gets_an_account_message_once(): void
public function test_unsubscribed_users_only_get_urgent_email(): void
public function test_a_bounced_address_gets_no_email_at_all(): void            // even urgent
public function test_sms_needs_a_confirmed_number_and_the_box(): void
public function test_test_mode_sends_to_the_test_address_only(): void          // assertSentOnDemand to test_email, nothing to the user
public function test_test_mode_without_a_test_address_sends_and_logs_nothing(): void
public function test_a_failed_sms_is_released_for_the_next_run(): void         // SmsFailed -> no row; next run with a working sender -> sent
public function test_a_dry_run_sends_and_logs_nothing(): void
// EmailUnverifiedRuleTest
public function test_reminders_go_out_on_days_1_3_and_7(): void                // travel; keys unverified_1/3/7; day 3 has sms
public function test_a_late_step_is_skipped(): void                            // created 10 days ago -> nothing; created 1d+49h ago -> nothing for day 1
public function test_it_stops_once_verified_or_when_verification_is_not_required(): void
public function test_admins_and_disabled_users_are_left_alone(): void
// FollowUpMailTest
public function test_it_is_written_in_the_users_language_with_the_unsubscribe_link(): void  // bn default subject differs from en; rendered body contains unsubscribeUrl
public function test_it_carries_the_one_click_headers(): void
```

- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run the three files and `tests/Feature/Admin/SettingsTest.php tests/Feature/MailLayoutTest.php`** — PASS. **Step 5: Pint, commit** `feat(followups): engine, send log and the unverified reminders`.

### Task 9: Setup messages

**Files:**
- Create: `api/app/Services/FollowUps/Rules/NoContainer.php`, `AwaitingConfig.php`, `Away.php`
- Modify: `FollowUpRunner::RULES`, both lang files
- Test: `api/tests/Feature/FollowUps/SetupRulesTest.php`

**Interfaces:**
- `NoContainer`: owners not `needsVerification()` with no container in any owned, non-deleted workspace; since = later of `created_at` and `email_verified_at`; days `[1,4]`; key `no_container_{d}`; `url` = `/app/containers/new`.
- `AwaitingConfig`: containers with status `awaiting_config` in owned, non-suspended workspaces; since = container `created_at`; days `[1,3]`; key `awaiting_config_{d}`; scope `container:{id}`; params `container` (name), `url` = `/app/containers/{id}`.
- `Away`: owners not `needsVerification()`, since = `last_seen_at ?? last_login_at ?? created_at`, due when `Steps::within(since + 3 days, now)`; none of their owned containers has `first_request_at`; key `away_3`; `url` = `/app`.
- Lang keys: `no_container_1`, `no_container_4`, `awaiting_config_1`, `awaiting_config_3`, `away_3`.

- [ ] **Step 1: Write failing tests** — one per rule for "due on each day", one for "stops when the condition ends" (container created; config pasted → status changes; a container received a request), one for the 48-hour skip, and `test_a_suspended_workspace_gets_no_setup_nudges`.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** — PASS. **Step 5: Pint, commit** `feat(followups): setup messages`.

### Task 10: Domain disconnected and data stopped

**Files:**
- Create: `api/app/Services/FollowUps/Rules/DomainDisconnected.php`, `DataStopped.php`
- Modify: `FollowUpRunner::RULES`, both lang files
- Test: `api/tests/Feature/FollowUps/HealthRulesTest.php`

**Interfaces:**
- Consumes: `domains.failing_since` (Task 6), table `usage_hourly` (`container_id`, `hour`, `requests`).
- `DomainDisconnected`: custom domains with `failing_since` set and `Steps::within(failing_since, now)`; recipient = the workspace owner; key `domain_disconnected`; scope `domain:{id}:{failing_since unix}`; channels `['email','sms']`; `urgent: true`; params `host`, `container`, `url` = `/app/containers/{id}`.
- `DataStopped`: containers with status `running` and `first_request_at` set, workspace not suspended and `limit_state != 'blocked'`, no domain with `failing_since`. `last` = end of the latest `usage_hourly` hour with `requests > 0` (hour + 1h). Due when `Steps::within(last + 48 hours, now)` and the requests in the 7 days up to `last` total at least 50. Key `data_stopped`; scope `container:{id}:{last unix}`; channels `['email','sms']`; params `container`, `url`.
- Lang keys: `domain_disconnected`, `data_stopped` (both with `sms`).

- [ ] **Step 1: Write failing tests**

```php
public function test_a_failing_domain_alerts_its_owner_by_email_and_sms_even_when_unsubscribed(): void
public function test_a_second_outage_of_the_same_domain_alerts_again(): void     // new failing_since -> new scope
public function test_data_stopped_fires_after_48_quiet_hours(): void
public function test_a_trickle_of_traffic_is_not_an_outage(): void               // 49 requests in 7 days -> nothing
public function test_data_stopped_stays_quiet_when_the_reason_is_known(): void   // paused; blocked; suspended; failing domain
public function test_traffic_coming_back_then_stopping_again_alerts_again(): void
```

- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** — PASS. **Step 5: Pint, commit** `feat(followups): domain disconnected and data stopped`.

### Task 11: Payment due and limit reached (SMS only)

**Files:**
- Create: `api/database/migrations/2026_12_29_100400_add_blocked_at_to_workspaces.php`, `api/app/Services/FollowUps/Rules/PaymentDue.php`, `LimitReached.php`
- Modify: `api/app/Services/Usage/LimitEvaluator.php` (set `blocked_at` when the state becomes `blocked`, null otherwise), `api/app/Models/Workspace.php` (cast), `FollowUpRunner::RULES`, both lang files
- Test: `api/tests/Feature/FollowUps/BillingRulesTest.php`; extend `api/tests/Feature/UsageLimitsTest.php`

**Interfaces:**
- `PaymentDue`: `GatewaySubscription` rows with status `past_due` and `Steps::within(current_period_end, now)` → scope `sub:{id}:{current_period_end unix}`; Cashier `Subscription` rows of type `workspace:{id}` with status `past_due` and `Steps::within(updated_at, now)` → scope `paddle:{id}:{updated_at unix}`. Recipient = workspace owner; key `payment_due`; channels `['sms']`; params `workspace`, `url` = `/app/billing`.
- `LimitReached`: workspaces with `limit_state = 'blocked'` and `Steps::within(blocked_at, now)`; key `limit_reached`; scope `workspace:{id}:{period_started_at unix}`; channels `['sms']`.
- Lang keys: `payment_due.sms`, `limit_reached.sms` (no email text).

- [ ] **Step 1: Write failing tests** — past-due taka subscription sends one SMS and no email; an active one sends nothing; a blocked workspace sends one SMS per period; `LimitEvaluator` sets and clears `blocked_at`.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run both files** — PASS. **Step 5: Pint, commit** `feat(followups): SMS for payment due and limit reached`.

### Task 12: Previews and the full text check

**Files:**
- Modify: `api/app/Support/MailPreviews.php`
- Test: `api/tests/Feature/FollowUps/FollowUpTextsTest.php`

**Interfaces:**
- `/dev/mail` gains `followup-{key}-{locale}` for every email key in both languages, built with the sample user, container and domain.

- [ ] **Step 1: Write failing tests**

```php
public function test_every_message_has_complete_text_in_both_languages(): void
// for each key a rule can produce: email keys need subject, non-empty lines, action, reason; sms keys need sms; in en and bn; no ':placeholder' left after filling the rule's params
public function test_every_follow_up_has_a_preview(): void   // MailPreviews::names() contains followup-unverified_1-bn … and each renders
```

- [ ] **Step 2: Run** — FAIL. **Step 3: Implement** (and fill any text gap the first test finds). **Step 4: Run all of `tests/Feature/FollowUps`** — PASS. **Step 5: Pint, commit** `feat(followups): previews for every message`.

### Task 13: Web — sign-up, Account page, unsubscribe page, admin switch

**Files:**
- Create: `web/app/pages/unsubscribe.vue`, `web/server/routes/unsubscribe.post.ts`, `web/app/components/app/AppMessagePreferences.vue`, `web/app/utils/phone.ts`
- Modify: `web/app/pages/register.vue`, `web/app/stores/auth.ts` (register body type), `web/app/utils/types.ts` (`User`: `locale`, `phone`, `phone_pending`, `sms_opt_in`, `marketing_opt_in`, `unsubscribed`), `web/app/pages/app/settings.vue`, `web/app/pages/admin/settings.vue`
- Test: `web/tests/unit/phone.test.ts`

**Interfaces:**
- Consumes: every API route above.
- `normalizePhone(input: string): string | null` in `phone.ts`, same rule as `PhoneNumber::normalize`.
- Sign-up: optional "Mobile number" field (hint `Optional. Bangladeshi mobile, e.g. 01712345678.`) and the two boxes, unticked, English label with the Bangla line under it (Global Constraints copy). Sent as `phone`, `marketing_opt_in`, `sms_opt_in`.
- Account page: a "Messages" card (the new component) between Profile and Two-factor: number (add → enter code → confirmed, with Change and Remove), the SMS box, the offers box, and "Email language" (বাংলা / English). Each change saves at once through `PATCH /api/v1/me/preferences` or the phone routes, then `auth.fetchMe()`.
- `/unsubscribe` (layout `auth`, reads `t`): loads `GET /api/v1/unsubscribe`; shows the masked address, a "Unsubscribe" button, and when `sms` is true a ticked "Also stop SMS" box; after the POST shows "You're unsubscribed. Urgent service emails, like a disconnected domain, still reach you."; a 404 shows "This link is not valid."
- `unsubscribe.post.ts`: forwards a POST on `/unsubscribe?t=…` to `{apiOrigin}/api/v1/unsubscribe?t=…` and answers its status with an empty body (Gmail's one-click POST lands on the same address as the page).
- Admin → Settings: a "Follow-ups" card with the enabled switch, the test-mode switch, test email and test phone, saved with the page's existing `save()`.

- [ ] **Step 1: Write the failing unit test** for `normalizePhone` (same cases as Task 3). Run `npm run test:unit -- phone` in `web/` — FAIL.
- [ ] **Step 2: Implement** `phone.ts` — PASS.
- [ ] **Step 3: Implement** the pages, component and server route.
- [ ] **Step 4: Run** `npm run test:unit` and `npx nuxi typecheck` in `web/` — expect no new failures.
- [ ] **Step 5: Commit** `feat(followups): sign-up boxes, Messages card, unsubscribe page`.

### Task 14: Verify in the running app

- [ ] **Step 1:** `php artisan test --compact` in `api/` — whole suite PASS.
- [ ] **Step 2:** Start the API and web dev servers; sign up with a number and both boxes ticked; confirm the code from `storage/logs/laravel.log` (no SMS key locally); check the Account page shows the number.
- [ ] **Step 3:** Open the unsubscribe link from `/dev/mail/followup-unverified_1-en`; confirm the button unsubscribes and a changed token shows the invalid message.
- [ ] **Step 4:** Turn follow-ups on in Admin → Settings with a test email; run `php artisan followups:run --dry-run`; confirm the table lists the expected rows.
- [ ] **Step 5:** Record what was and was not checked in the hand-over message.
