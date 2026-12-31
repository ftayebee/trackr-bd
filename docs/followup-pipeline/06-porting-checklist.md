# 6. Porting checklist

Build in this order. Each phase ends with something you can check, and the module is safe to deploy after
every phase because the master switch is off until the end.

## Before you start: answer these for the new product

1. **Who gets follow-ups?** One person per account (owner, creator, billing contact). Who never does (staff,
   disabled users, suspended accounts)?
2. **What are the steps of setup**, from sign-up to "it works"? Each step that people get stuck on is a
   reminder series (pattern A in 03).
3. **What can break after setup** that the customer must fix (a DNS record, an expired token, a disconnected
   integration)? Each is an incident alert (pattern C). For each, how does the app find out, and how does it
   know the fault is not its own?
4. **What does the product already email** (invoices, limit warnings, password resets)? A follow-up must not
   repeat those.
5. **Which facts are missing?** Go through the table "The loops around the run" in 01. Every missing fact is
   a column and a writer to add first.
6. **Email only, or SMS too?** SMS adds the phone verification flow, a provider and quiet hours. Leave it out
   if the product has no phone numbers; the runner works with email alone.
7. **Languages** and the default one.
8. **Mail provider** and whether it offers a bounce and complaint webhook.

## Phase 1: the core (copy as is)

| Build | Trackr file to copy from |
|---|---|
| `followup_sends` migration and model | `database/migrations/2026_12_29_100300_create_followup_sends_table.php`, `app/Models/FollowUpSend.php` |
| `Due`, `FollowUpRule`, `Steps` | `app/Services/FollowUps/` |
| `Owners` (adapt to your account model) | `app/Services/FollowUps/Owners.php` |
| `FollowUpRunner` with an empty rule list | `app/Services/FollowUps/FollowUpRunner.php` |
| The command with `--dry-run`, scheduled hourly | `app/Console/Commands/RunFollowUps.php`, `routes/console.php` |
| Settings `followups.enabled`, `test_mode`, `test_email` | `app/Support/SettingsRegistry.php` |

**Check:** with a fake rule in a test, a due message is sent once, a second run sends nothing, nothing runs
while the switch is off, and a dry run sends and logs nothing.

## Phase 2: consent

| Build | Trackr file |
|---|---|
| User columns `locale`, `unsubscribed_at`, `email_bounced_at`, `last_seen_at` | `2026_12_29_100000_add_follow_up_columns_to_users.php` |
| `UnsubscribeToken` | `app/Support/UnsubscribeToken.php` |
| Unsubscribe API (GET shows, POST unsubscribes) and page | `app/Http/Controllers/Api/UnsubscribeController.php`, `web/app/pages/unsubscribe.vue` |
| Bounce and complaint webhook | `app/Http/Controllers/ResendWebhookController.php` |
| Middleware that writes `last_seen_at` at most every 5 minutes | `app/Http/Middleware/TrackLastSeen.php` |
| Clear `email_bounced_at` when the email address changes | wherever the product changes an email |

**Check:** opening the link changes nothing; pressing the button unsubscribes; a POST with no body
unsubscribes; a tampered token gets 404; a webhook call with a wrong or old signature gets 401; a permanent
bounce marks the address; a complaint unsubscribes.

## Phase 3: the email

| Build | Trackr file |
|---|---|
| `Messages` registry (start with one message) | `app/Services/FollowUps/Messages.php` |
| Default texts in each language | `lang/en/followups.php`, `lang/bn/followups.php` |
| `Texts` reader (file defaults only at first) | `app/Services/FollowUps/Texts.php` |
| `Links` helper | `app/Services/FollowUps/Links.php` |
| The one email class, on the product's mail layout | `app/Notifications/FollowUpMail.php` |

**Check:** the email is in the user's language, has the unsubscribe line and both headers, an urgent one has
neither, a test copy has a token-free link and a marked subject, and `failed()` deletes the send-log row.

## Phase 4: the rules

One rule at a time, each with its tests, following the checklist in 03. Start with the series closest to
sign-up: it has the most people in it and needs no new facts.

**Check for each rule:** due at its moment; not before; not 48 hours after; not for staff, disabled users or
suspended accounts; scope behaves as intended; every guard has a test. Then run `--dry-run` against a copy of
real data and read the list: are these the people you expected?

## Phase 5: SMS (skip if not needed)

| Build | Trackr file |
|---|---|
| `SmsSender` interface, the provider class, the unconfigured and log senders, `SmsFailed` | `app/Services/Sms/` |
| The binding that picks one | `app/Providers/AppServiceProvider.php` |
| User columns `phone`, `phone_verified_at`, `sms_opt_in_at`; `phone_verifications` table | `2026_12_29_100000_add_follow_up_columns_to_users.php`, `2026_12_29_100100_create_phone_verifications_table.php` |
| Phone verification with its limits | `app/Services/PhoneVerifier.php`, `app/Http/Controllers/Api/PhoneController.php` |
| Phone field and SMS box on sign-up and the account page | web pages |
| Settings `followups.sms_api_key`, `sms_daily_codes`, `test_phone`, SMS hours | `SettingsRegistry.php` |

**Check:** an SMS needs a confirmed number and the box; it is in the user's language; it waits at night and
goes in the morning; an urgent one does not wait; a failed one is released; a retry keeps its idempotency
key; every code limit holds.

## Phase 6: the admin panel

In this order, since each is useful without the next:

1. The Follow-ups card: switches and test targets.
2. Keys as secrets (if a separate mail provider or SMS is used).
3. Timings: `Timing` class, the `followups.day_*` settings, the fields.
4. Texts: `followup_texts` table, save, validate, preview, reset, the page.

**Check:** a saved key is never returned; a later reminder cannot be set before an earlier one; a text with an
unknown placeholder is refused; a preview saves nothing; resetting brings the default back.

## Tests Trackr has, by file

Use the names as a list of behaviours to cover. All are in `api/tests/Feature/FollowUps/`.

| File | Covers |
|---|---|
| `FollowUpRunnerTest` | Switch, once only, per-thing scope, consent, test mode, failed sends released, one failure does not stop the rest, quiet hours, dry run |
| `EmailUnverifiedRuleTest`, `SetupRulesTest` | The reminder series and the stayed-away nudge |
| `HealthRulesTest`, `DomainRecheckTest` | Incident alerts, their guards, the health check that feeds them |
| `BillingRulesTest` | Payment due and limit reached |
| `FollowUpMailTest`, `FollowUpTextsTest` | The email's content, headers, languages |
| `UnsubscribeTest`, `ResendWebhookTest` | Consent in and out |
| `PhoneVerificationTest`, `SmsSenderTest`, `SignupConsentTest`, `ContactFactsTest` | Phone codes and limits, the SMS senders, consent boxes, stored contact facts |
| `FollowUpKeysTest`, `EditableTextsTest`, `EditableTimingsTest` | The admin panel |

The twenty runner tests are the ones to port first; they pin down the ten design rules in the README.

## Going live

1. Deploy with the switch off. Run `followups:run --dry-run` on production and read the list.
2. Save the test email (and number). Switch follow-ups on with test mode on. For a few days, read what
   arrives: every message is written for a real customer but delivered to you.
3. Fix wording in the texts page.
4. Turn test mode off. Because of the 48-hour window, only people whose message became due in the last two
   days are written to; nobody gets a backlog.
5. Watch the first runs' output and the bounce and complaint events.

## Deliverability lessons from Trackr's first weeks

These are outside the module but decide whether it works at all. In December 2026 Trackr's mail server
delivered every confirmation email to Gmail within a minute, and still only 2 of 10 new sign-ups confirmed.

- **A new domain and server land in spam** however correct SPF, DKIM, DMARC and reverse DNS are. Reputation
  takes weeks of steady volume. Decide early whether to warm up your own server or use an established sender
  for the emails that must arrive.
- **Links in emails must outlive a day in the spam folder.** A 60-minute confirmation link was dead by the
  time people found the email. It now lasts 3 days and is a setting.
- **Say where to look.** The waiting screen now names the Spam and Promotions folders and the email's subject.
- **Never send bursts of identical emails.** Six resends to one person in a minute teaches a mail provider
  that you are a spammer. Resend buttons rest after a press, and an admin can resend to one person once in
  five minutes.
- **Monitor the mail server, not only the app.** For six days the app queued emails correctly while the mail
  server could not resolve any recipient's domain. The app saw no error.
- **Reminders by SMS exist for this reason**: the second "confirm your email" reminder also goes by SMS,
  because for some people no email ever reaches the inbox.

## If the other product is not Laravel

The design does not depend on the framework. What you need from any stack:

- a scheduler that can run one job hourly without overlap;
- a table with a unique index, and an insert that fails cleanly on a duplicate;
- a mail queue with retries and a hook that runs when every retry has failed;
- an HMAC function and a constant-time comparison;
- a settings store that can hold encrypted values.

Port `Steps` and the `deliver()` function line by line (both are in 01 and 03), then write the rules in the
new stack's query language.
