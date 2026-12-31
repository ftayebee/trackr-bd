# 5. The admin panel

Source in Trackr: `api/app/Support/SettingsRegistry.php`, `api/app/Support/Settings.php`,
`api/app/Services/FollowUps/Texts.php`, `api/app/Services/FollowUps/Timing.php`,
`api/app/Http/Controllers/Admin/FollowUpTextAdminController.php`, `api/app/Support/MailPreviews.php`,
`web/app/pages/admin/settings.vue`, `web/app/pages/admin/followup-texts.vue`.

Everything an operator needs is in the admin panel. Nothing is set in the env file, so the person running the
product never has to open the server or the code.

## The Follow-ups card (Admin → Settings)

Four groups, each with its own save button:

**1. Switches**
- Send follow-ups (off by default)
- Test mode (on by default), with a note that nothing reaches customers while it is on
- Test email address, test mobile number

**2. Keys**
- Email provider API key
- Webhook signing secret, with the webhook address shown next to it to copy into the provider
- SMS provider API key
- Phone codes per day

Each key field is empty when the page loads. The API never returns a saved key; it returns
`{ set: true, hint: "k3f9" }`, and the page shows "Saved (ends in k3f9). Leave empty to keep it." with a
Remove button. Typing a new value replaces the key, an empty field keeps it, and Remove sends
`{ clear: true }` for that key.

**3. Timing**
- One number field per reminder, grouped by series ("Email not confirmed: first, second, third reminder")
- Hours of silence before the "stopped receiving data" alert
- SMS hours, from and until

**4. A link to the texts page**

## How a setting is defined

One registry lists every key with its type, default and validation rules. The settings API reads and writes
only keys from that registry.

```php
'followups.enabled'   => ['type' => 'bool', 'default' => false, 'rules' => ['boolean']],
'followups.test_mode' => ['type' => 'bool', 'default' => true,  'rules' => ['boolean']],
'followups.resend_api_key' => [...$string(), 'secret' => true],
'followups.day_unverified_3' => $day(3, after: 'unverified_1', before: 'unverified_7'),
'followups.sms_from_hour' => ['type' => 'int', 'default' => 9, 'rules' => ['integer', 'between:0,23', 'lt:followups.sms_until_hour']],
```

Three details worth copying:

- **`secret => true`** means encrypted at rest and never returned. The audit log records which keys
  changed, never a value, for every setting.
- **Cross-field rules** (`after`, `before`, `lt`, `gt`): a later reminder must be on a later day. The
  validation fills in the saved values of the fields that were not sent, so the rule also holds when only one
  of the two numbers is changed.
- **Saving a key that affects configuration** (the mail provider key) rebuilds that configuration at once.

## Timings are read in one place

Rules and the runner never call the settings store directly. They ask `Timing`:

```php
Timing::days('unverified_1', 'unverified_3', 'unverified_7');  // ['unverified_1' => 1, ...]
Timing::dataStoppedHours();                                    // 48
Timing::smsHours();                                            // [9, 21]
Timing::placeholders('data_stopped');                          // ['hours' => 48]
```

The last one matters for the words: a text that says "no data for 48 hours" would become wrong the moment the
setting changes. Such texts use `:hours` or `:days`, and `Texts` fills them from `Timing`.

## Texts (Admin → Follow-up texts)

Every message, plus the shared greeting, sign-off and unsubscribe line, in every language.

**Storage.** Defaults live in language files (`lang/en/followups.php`, `lang/bn/followups.php`), one entry
per message key:

```php
'unverified_3' => [
    'subject' => 'Your account is still waiting for you',
    'lines'   => ['First paragraph.', 'Second paragraph.'],
    'action'  => 'Open the dashboard',
    'reason'  => "You're receiving this because you created an account and have not confirmed your email.",
    'sms'     => 'Example: your email is not confirmed yet. Sign in at :site to finish.',
],
```

A text changed in the admin panel is a row in `followup_texts` (key, language, part). A part with no row uses
the default. Saving an empty text, or the default unchanged, deletes the row, so the table holds only real
changes and a later improvement of a default still reaches everyone who never edited it.

**One reader.** `Texts::line($key, $part, $locale, $replace)` and `Texts::lines(...)` are the only way the
email and the SMS get their words. Stored texts are cached and the cache is cleared on save.

**Rules on save.**

| Part | Limit |
|---|---|
| `subject` | 150 characters |
| `lines` (email body) | 5,000 characters, at most 8 paragraphs |
| `action` (button) | 40 characters |
| `reason` (footer) | 300 characters |
| `sms` | 480 characters |
| shared greeting, sign-off | 80 characters each |
| shared unsubscribe line | 300 characters, and it must keep `:url` |

Only the placeholders that message has may be used (`Messages::PLACEHOLDERS`); an unknown `:name` is refused
with a message naming it. That stops a typo from going out as literal text.

**Preview.** `POST …/followup-texts/{key}/{locale}/preview` renders the typed texts with sample values and
saves nothing. The email is rendered as a test copy, so its unsubscribe link has no token.

**Reset.** `DELETE …/followup-texts/{key}/{locale}` removes every saved part of that message in that language.

**Endpoints.**

| Method and path | Purpose |
|---|---|
| `GET /api/v1/admin/followup-texts` | Every message with its label, channels, placeholders, defaults and saved texts |
| `PUT /api/v1/admin/followup-texts/{key}/{locale}` | Save parts |
| `DELETE /api/v1/admin/followup-texts/{key}/{locale}` | Reset to defaults |
| `POST /api/v1/admin/followup-texts/{key}/{locale}/preview` | Render without saving |

**Audit.** Each change is recorded with the message, language and which parts changed. The text itself is
not copied into the audit log.

## Message names never change

`unverified_3` is "the second reminder to confirm the email", whatever day it is moved to and whatever its
words become. Saved texts, timing settings and the send log all refer to it. The admin labels therefore
describe the role ("second reminder, with SMS"), not the day. Renaming a key after launch would let everyone
who already received that message receive it again.

## Previews for developers

Trackr lists every follow-up, in both languages, on its mail preview page (`/dev/mail`) next to the other
emails. It costs a few lines once the single email class exists, and it is the fastest way to review wording
with someone who does not use the admin panel.
