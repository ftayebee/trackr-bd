# Follow-up emails and SMS inside the app: design

## Why
Marketain's brief (29 Dec 2026) asks for six additions to trackr.bd so that n8n can send follow-up emails and SMS. The owner decided on 29 Dec 2026 to run the whole thing inside the app instead: one system on the VPS, no outside tool holding customer data or deciding who gets a message. The app decides who qualifies, sends, and keeps the log.

## Goals
1. **Follow-up engine.** An hourly job finds workspace owners who qualify for a message, sends each message once, and records it in a send log.
2. **Messages and timing** (texts drafted in Bangla and English; Marketain reviews them on the preview page):

   | Message | When | Channel |
   |---|---|---|
   | Email unverified | 1, 3 and 7 days after sign-up, while verification is required and missing | Email; SMS on day 3 |
   | No container | 1 and 4 days after sign-up, verified, no container in any owned workspace | Email |
   | Awaiting config | 1 and 3 days after a container was created and still has no GTM config | Email |
   | Away 3 days | Once: dashboard not opened for 3 days and no container has received a request | Email |
   | Domain disconnected | When a custom domain's `failing_since` is set | Email and SMS; email goes out even if unsubscribed |
   | Data stopped | A running container that had traffic has had no request for 48 hours | Email and SMS |
   | Payment due | A subscription is past due | SMS only (the app already emails) |
   | Limit reached | The workspace is blocked for the month | SMS only (the app already emails) |

3. **Master switch and test mode** in Admin → Settings: `followups.enabled` (off by default), `followups.test_mode` (on by default), `followups.test_email`, `followups.test_phone`. In test mode every message goes to the test address or number only.
4. **Unsubscribe page** at `trackr.bd/unsubscribe?t=…`: signed token that never expires, works signed out. `GET` shows one confirm button; `POST` to the same address unsubscribes at once (Gmail one-click). The page also turns SMS off.
5. **Hourly DNS recheck** of every active custom domain with all configured resolvers (two today). Two failed checks in a row set `failing_since` to the first failure; a good check clears it.
6. **Bounce handling.** A signature-checked Resend webhook: a permanent bounce marks the address as bounced, a spam complaint unsubscribes. Changing the email address clears the bounce.
7. **Offers box** on sign-up, unticked: stored as `marketing_opt_in` with its date. Existing users are `false`. No offer email is built.
8. **Phone number.** Optional on sign-up and on the Account page; saved only after a 6-digit SMS code is confirmed; a separate unticked "SMS about urgent issues" box; code requests limited per user, number and IP.
9. **Language.** Messages go out in Bangla unless the user chose English on the Account page.

## Non-goals
- The brief's user feed endpoint (Task 1): nothing reads it without n8n. The facts it needed are stored instead (last dashboard open, language, consent flags).
- Offer or campaign emails.
- Editing texts or timings from the admin panel: they live in code and language files.
- Changing which server sends the existing emails.
- A dashboard warning for a failing domain.

## Anti-goals
- The same message reaching a customer twice, or a follow-up repeating news the app already emails (overdue invoice, failed payment, usage limit).
- A backlog blast on the day the switch is turned on.
- A real customer getting a message while test mode is on.
- An email scanner unsubscribing someone by opening the link.
- A mistyped phone number receiving another person's messages.
- Secrets (API keys, the webhook secret) in the repository or in a response.

## Approaches
- **Chosen: rules in code, run by the scheduler.** Each message is a small rule class that returns who is due; one command runs them hourly and one table records what was sent. It matches how `plans:notify-ending` and `domains:enforce-limits` already work, and tests can cover every rule.
- Rejected: n8n reading a feed (the brief). A second system holding customer data, and duplicate emails are hard to prevent from outside.
- Rejected: rules stored in the database and edited in the admin panel. Much more to build, and nobody has asked to edit them there.

## Decided with the owner
- Everything runs in the app; no n8n.
- Draft texts are written now in both languages, with the timings in the table above.
- Follow-ups are sent through Resend; existing emails stay on the current mail server.
- Payment due and Limit reached add SMS only.
- Offers: consent is stored, nothing is sent.
- Work happens on a branch; keys were first planned for the server's env file; since 29 Dec 2026 they are saved in Admin → Settings → Follow-ups (see the last section).

## Left to the builder (my calls)
- **Who gets follow-ups:** the owner of each workspace (`workspaces.owner_id`), skipping admins, disabled users and deleted workspaces. A user who owns several workspaces is treated per workspace for container, domain, billing and usage messages, and once for account messages.
- **Late steps are skipped.** A step is sent only within 48 hours of the moment it became due, so switching the system on never mails the backlog.
- **Send log:** table `followup_sends` (user, message key, scope such as the container or domain, channel, test flag, sent time), unique per user + key + scope + channel + test flag.
- **Stops:** email follow-ups stop for unsubscribed or bounced users, except Domain disconnected, which ignores unsubscribe. SMS always needs a confirmed number and the SMS box ticked.
- **Resend without a new package:** a second mailer named `followups` uses Resend's SMTP service, configured from the Resend API key saved in the admin panel; with none saved it falls back to the default mailer. The webhook verifies Resend's Svix signature with the signing secret saved in the admin panel.
- **Emails** use the existing Trackr layout, carry the unsubscribe link, and set `List-Unsubscribe` and `List-Unsubscribe-Post` headers.
- **SMS** goes through SMSFlow BD's send API with the key saved in the admin panel; with no key the message is logged instead of sent.
- **Phone numbers:** Bangladeshi mobiles only, stored as `+8801XXXXXXXXX`. Codes last 10 minutes and allow 5 tries. Limits: 1 code a minute and 5 a day per user, 3 a day per number, 10 a day per IP.
- **Last dashboard open:** `users.last_seen_at`, written at most every 5 minutes by a middleware on the signed-in API routes.
- **DNS recheck:** a check fails when at least one resolver answered and none saw the right record. No answer at all, or a Cloudflare-proxied answer, changes nothing. The domain's status stays `active`.
- **Data stopped:** needs at least 50 requests in the 7 days before the last one; skipped when the container is paused or disabled, the workspace is blocked or suspended, or one of its domains is failing.
- **Previews:** every follow-up, in both languages, is listed on `/dev/mail`.
- **Dry run:** `followups:run --dry-run` prints what would be sent and sends nothing.

## Changes after the branch review

- **Test mode:** a test copy shows the unsubscribe line but its link carries no token and it has no one-click header, so it cannot unsubscribe the real customer.
- **Failed sends:** an email that fails every retry, or any delivery that throws, gives its send-log row back; the next hourly run sends it again while it is still due. One failing rule or delivery does not stop the rest of the run.
- **SMS retries:** the idempotency key is a hash of user, message, scope and test flag, so a retry carries the same key.
- **Phone codes:** at most a set number of codes a day for everyone together (default 300). Past it no code is sent and admins get the "Daily limit of SMS codes reached" alert once that day.
- **Quiet hours:** SMS other than the domain alert are sent between 09:00 and 21:00 Bangladesh time; one that falls outside waits for the next run inside those hours.
- **Domain disconnected:** at most one alert per domain per day.
- **Data stopped:** also skipped when fewer than 24 of the last 48 hours have any counted request on the whole platform (our own counting was down), and when one of the container's domains is not routed (`over_limit`).
- **Payment due:** taka gateways only (the ones invoiced by the app). Paddle and Stripe are not covered.
- **No SMS key in production:** sends fail and the user is told the code could not be sent; nothing is written to the log.
- **Urgent alert:** the domain-disconnected email has no unsubscribe line or header.

## Keys in the admin panel

The owner asked for nothing to be set up through the env file. Four settings on the Follow-ups card of Admin → Settings replace the env values:

- **Resend API key** (`followups.resend_api_key`): follow-up emails go through `smtp.resend.com` with it. Empty means the normal mailer.
- **Resend webhook signing secret** (`followups.resend_webhook_secret`): empty means every webhook call is refused.
- **SMSFlow BD API key** (`followups.sms_api_key`): empty means no SMS (production fails the send, development logs it).
- **Phone codes per day** (`followups.sms_daily_codes`, default 300).

The three keys are encrypted at rest and never returned; the card shows only that one is saved and its last four characters, and has a remove button for each. The card also shows the webhook address to enter in Resend. The env file is no longer read for any of these.

## Texts in the admin panel

The owner asked for the message texts to be editable without touching code. Admin → Follow-up texts lists every message plus the shared greeting, sign-off and unsubscribe line, in Bangla and English.

- **Storage:** table `followup_texts`, one row per message, language and part (subject, email text, button, footer note, SMS). A part with no row uses the default from `lang/{locale}/followups.php`. Saving an empty text, or the default unchanged, removes the row.
- **Reading:** `App\Services\FollowUps\Texts` is the only place the email and the SMS get their words from.
- **Rules on save:** a length limit per part, at most 8 paragraphs, only the placeholders that message has (`Messages::PLACEHOLDERS`), and the unsubscribe line must keep `:url`.
- **Preview:** renders the typed texts with sample names without saving them; the email is shown as a test copy, so its unsubscribe link has no token.
- **Reset:** removes every saved part of one message in one language.
- **Not editable:** who gets a message and when (the timings stay in the rule classes), and the SMS hours.
- Changes are recorded in the audit log with the message, language and parts, never the text.

## Timings in the admin panel

The owner asked for the timings to be editable too. Admin → Settings → Follow-ups → Timing holds them; `App\Services\FollowUps\Timing` is the only place the rules and the runner read them from.

- **Reminder days** (1 to 60): email not confirmed (1, 3, 7), no container (1, 4), container waiting for its config (1, 3), stayed away (3). A later reminder of a series must have a later day than the one before it; the check also holds when only one of the two is sent.
- **Data stopped:** hours without a request (24 to 168, default 48). The "was our own counting working" guard needs requests in at least half of those hours.
- **SMS hours:** from and until, Bangladesh time (default 9 to 21). Urgent alerts ignore them, as before.
- **Message names stay:** `unverified_3` is the second reminder whatever day it is on, so saved texts and the record of what was sent keep working. The admin labels no longer name a day.
- **Texts name the time through placeholders:** `:days` (second config reminder) and `:hours` (data stopped), filled by `Texts` from the settings, in Bangla digits for Bangla.
- **Not editable:** the 48-hour window in which a due message may still go out, and the 50-request minimum for a data-stopped alert.
