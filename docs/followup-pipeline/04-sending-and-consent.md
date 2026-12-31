# 4. Sending and consent

Source in Trackr: `api/app/Notifications/FollowUpMail.php`, `api/app/Services/Sms/`,
`api/app/Support/UnsubscribeToken.php`, `api/app/Http/Controllers/Api/UnsubscribeController.php`,
`api/app/Http/Controllers/ResendWebhookController.php`, `api/app/Services/PhoneVerifier.php`,
`web/app/pages/unsubscribe.vue`.

## Who may receive what

| Channel | Sent when |
|---|---|
| Email | The address has not bounced, **and** the person has not unsubscribed or the message is urgent |
| SMS | The person has a confirmed phone number **and** ticked the SMS box |

```php
private function mayReceive(Due $due, string $channel): bool
{
    $user = $due->user;

    return $channel === 'email'
        ? $user->email_bounced_at === null && ($due->urgent || $user->unsubscribed_at === null)
        : $user->canReceiveSms();   // phone !== null && sms_opt_in_at !== null
}
```

This is the only place consent is checked. Urgent messages are a short, fixed list in code
(`Messages::URGENT`), not something a rule decides freely: in Trackr only "your domain is disconnected".

## Email

One email class serves every message. It takes the user, the message key, the placeholder values, the test
flag, the urgent flag and the send-log id.

- **Words** come from `Texts` in the user's language: subject, paragraphs, button label, footer reason, plus
  the shared greeting, sign-off and unsubscribe line.
- **Layout** is the product's normal transactional layout, so a follow-up looks like every other email.
- **Names people typed** (a container name, a domain) are escaped before they go into a Markdown line.
- **Unsubscribe line and headers** on every non-urgent email:

  ```
  List-Unsubscribe: <https://example.com/unsubscribe?t=TOKEN>
  List-Unsubscribe-Post: List-Unsubscribe=One-Click
  ```

  Gmail and Yahoo expect both from bulk senders, and they give the reader the mail client's own unsubscribe
  button.
- **Urgent emails** have no unsubscribe line and no header, since unsubscribing would not stop them.
- **Test copies** have the subject prefixed with `[Test for customer@address]`, show the unsubscribe line with
  a link that carries no token, and have no one-click header. A test copy can never unsubscribe the customer.
- **Queued with retries.** When every retry fails, `failed()` gives the send-log row back (see 01).
- **Mailer.** If a Resend key is saved, the email goes through a second mailer (`smtp.resend.com`, the key as
  password); with no key it uses the app's default mailer. The switch is one line at the end of `toMail()`.
  Saving the key in the admin panel rebuilds the mailer configuration at once, with no restart.

A separate mailer for follow-ups keeps reminder volume and complaints away from the reputation of the mail
that must arrive (password resets, invoices). Whether it is worth it depends on volume.

## SMS

```php
interface SmsSender
{
    /** @throws SmsFailed when the provider refuses the message or cannot be reached */
    public function send(string $to, string $message, string $idempotencyKey): void;
}
```

Three implementations, chosen when the app resolves the interface:

| Condition | Class | Behaviour |
|---|---|---|
| A key is saved | The provider class (Trackr: `SmsFlowSender`) | One HTTP POST, 10-second timeout, `Idempotency-Key` header |
| No key, production | `UnconfiguredSmsSender` | Throws: the send fails and is retried, nothing is silently lost |
| No key, development | `LogSmsSender` | Writes the message to the log |

Porting to another SMS provider means writing one class with one method.

- **Idempotency key**: a hash of user id, message key, scope and test flag. A retry of the same message has
  the same key, so a request that timed out after the provider accepted it does not reach the phone twice.
  If the provider has no idempotency support, treat a timeout as sent and keep the claim.
- **Text**: one part of the message's texts (`sms`), in the user's language, limited to 480 characters. Links
  are written without `https://` to save characters.
- **Quiet hours**: an SMS that can wait is sent only between two hours of the day in the customers' time zone
  (Trackr: 09:00 to 21:00, Asia/Dhaka, both editable). Urgent SMS ignore them.

## Unsubscribe

**Token.** The user's id plus an HMAC of it made with the app key, both base64url:

```php
public static function for(User $user): string
{
    return self::encode((string) $user->getKey()).'.'.self::sign((string) $user->getKey());
}

private static function sign(string $id): string
{
    return self::encode(hash_hmac('sha256', "unsubscribe|{$id}", (string) config('app.key'), true));
}
```

It never expires, because the link in a two-year-old email must still work. It is compared with
`hash_equals`. It grants one thing only: unsubscribing that user.

**Page.** `https://example.com/unsubscribe?t=…`, usable signed out.

| Request | Effect |
|---|---|
| `GET /api/v1/unsubscribe?t=…` | Returns the masked address (`r***@example.com`) and the current state. Changes nothing. |
| `POST /api/v1/unsubscribe?t=…` | Sets `unsubscribed_at`. With `sms=false` in the body, also clears the SMS consent. |

The page shows one confirm button. Opening the link must not unsubscribe: mail scanners and link previews
open every link. The POST without any body is what a mail client's one-click button sends, so it must work
with no form fields. Both routes are rate-limited (30 a minute) and return 404 for a bad token.

## Bounces and complaints

The mail provider calls a webhook. In Trackr that is Resend, signed with Svix's scheme:

1. Read the raw body before any parsing.
2. Refuse if the secret is not saved, a header is missing, or the signed timestamp is more than 5 minutes
   from now (a captured request cannot be replayed later).
3. Compute `base64(HMAC-SHA256("{svix-id}.{svix-timestamp}.{body}", secret))` and compare it, with
   `hash_equals`, to each `v1,…` entry of the `svix-signature` header. The secret is the part after `whsec_`,
   base64-decoded.
4. `email.bounced`, unless marked temporary: set `email_bounced_at` for those addresses.
   `email.complained`: set `unsubscribed_at`.
5. Answer 200 for every correctly signed call, also for event types that are ignored.

The route has no session and no CSRF check. Changing one's email address clears `email_bounced_at`.

For another provider only steps 2 to 4 change: its signature scheme and its event names.

## Test mode

While `followups.test_mode` is on:

- every email goes to `followups.test_email`, every SMS to `followups.test_phone`;
- with no test target saved, nothing is sent and nothing is logged;
- sends are logged with `test = true`, a separate space in the unique index, so turning test mode off later
  sends the real message as if the test never happened;
- test emails are marked in the subject and cannot unsubscribe anyone.

The messages are still written for the real customer (their name, their language, their container), which is
the point: you read exactly what they would have received.

## Phone numbers

Only needed with SMS. The rules that keep a mistyped number from getting someone else's messages:

- A number is saved on the user **only after** a 6-digit code sent to it is confirmed.
- Codes are stored hashed, last 10 minutes, and allow 5 wrong tries.
- Limits on asking for a code: 1 a minute and 5 a day per user, 3 a day per number, 10 a day per IP, and a
  total per day for everyone (default 300, a setting). Past the total, no code is sent and the admins get one
  alert that day. These limits are what stops the form from being used to send SMS at your cost.
- Consent is a separate, unticked box ("SMS about urgent issues"). A confirmed number without the box
  receives nothing.
- One format is accepted and stored (Trackr: `+8801XXXXXXXXX`). The column is unique.

## Language

Each user has a `locale`. A message is written in it, with one default for everyone who never chose
(Trackr: Bangla unless the user picked English). Numbers inside texts follow the language too (Bangla digits
in Bangla texts).
