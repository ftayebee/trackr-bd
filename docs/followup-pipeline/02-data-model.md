# 2. Data model

Source in Trackr: `api/database/migrations/2026_12_29_*.php`, `api/app/Support/SettingsRegistry.php`.

The module adds two tables of its own, one table for phone codes, and a handful of columns on tables the
product already has. None of the migrations changes or removes existing data.

## Tables the module owns

### `followup_sends`: the send log

```php
Schema::create('followup_sends', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('key', 40);                 // message key, e.g. unverified_3
    $table->string('scope', 80)->default('');  // what it is about; '' = the account
    $table->string('channel', 8);              // email | sms
    $table->boolean('test')->default(false);   // sent in test mode
    $table->timestamp('sent_at');
    $table->unique(['user_id', 'key', 'scope', 'channel', 'test']);
    $table->index('sent_at');
});
```

- The **unique index is the whole "never twice" guarantee**. Do not replace it with a lookup.
- `test` is part of the index so that trying a message out in test mode does not use up the real one.
- `scope` defaults to an empty string, not null: a unique index treats nulls as different, which would allow
  duplicates.
- A row is deleted again when its send fails (see 01), so the table holds only messages that went out or are
  in the mail queue.

### `followup_texts`: texts changed in the admin panel

```php
Schema::create('followup_texts', function (Blueprint $table) {
    $table->id();
    $table->string('key', 40);      // message key, or "shared"
    $table->string('locale', 5);
    $table->string('part', 20);     // subject | lines | action | reason | sms | greeting | ...
    $table->text('value');
    $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
    $table->unique(['key', 'locale', 'part']);
});
```

A part with no row uses the default from the language file. See 05.

### `phone_verifications`: one pending SMS code per user

| Column | Purpose |
|---|---|
| `user_id` (unique) | One pending code per user; a new request replaces it |
| `phone` | The number the code was sent to, not yet saved on the user |
| `code_hash` | Hash of the 6-digit code; the code itself is never stored |
| `attempts` | Wrong tries so far (5 allowed) |
| `expires_at` | 10 minutes after sending |

Only needed if the product sends SMS.

## Columns on `users`

| Column | Type | Written by | Read by |
|---|---|---|---|
| `locale` | 2 chars, nullable | Account page | Which language a message is written in |
| `phone` | 16 chars, nullable, unique | Saved only after the SMS code is confirmed | SMS target |
| `phone_verified_at` | timestamp | Phone confirmation | A record of when the number was confirmed |
| `sms_opt_in_at` | timestamp | The separate "SMS about urgent issues" box | SMS consent |
| `marketing_opt_in_at` | timestamp | The unticked offers box on sign-up | Stored only; nothing is sent on it |
| `unsubscribed_at` | timestamp | Unsubscribe page; spam complaint | Email consent |
| `email_bounced_at` | timestamp | Permanent bounce; cleared when the email changes | Email consent |
| `last_seen_at` | timestamp | Middleware, at most every 5 minutes | The "stayed away" rule |

Consent is stored as a timestamp, not a boolean: it records when the person agreed or withdrew.

## Columns on product tables (Trackr's, as examples)

| Table | Column | Why |
|---|---|---|
| `domains` | `health_checked_at`, `health_failed_at`, `failing_since` (indexed) | The health check and the "domain disconnected" alert |
| `workspaces` | `blocked_at` (indexed) | The "limit reached" SMS |
| `usage_hourly` | an index on `hour` | The "data stopped" rule scans recent hours |

In another product these become whatever its health checks and billing need. The pattern to keep is
`failing_since`: a single timestamp that is set when a problem is confirmed and cleared when it is gone. It
gives the rule both the trigger and the moment the 48-hour window starts from.

## Settings

All of these are saved in the admin panel, not in the env file. Trackr keeps them in one registry with a type,
a default and validation rules per key.

### Switches

| Key | Type | Default | Meaning |
|---|---|---|---|
| `followups.enabled` | bool | `false` | Master switch |
| `followups.test_mode` | bool | `true` | Every message goes to the test targets |
| `followups.test_email` | string | empty | Where test emails go |
| `followups.test_phone` | string | empty | Where test SMS go |

The defaults matter: a fresh install sends nothing, and switching it on first sends only to the test targets.

### Keys (secrets)

| Key | Meaning when empty |
|---|---|
| `followups.resend_api_key` | Follow-up emails use the app's normal mailer |
| `followups.resend_webhook_secret` | Every webhook call is refused |
| `followups.sms_api_key` | No SMS: production fails the send, development writes it to the log |
| `followups.sms_daily_codes` (int, default 300) | Limit on phone codes per day for everyone together |

Secrets are encrypted at rest and never returned by the settings API. The API answers
`{ set: true, hint: "…last four characters" }` for each.

### Timings

| Key | Default | Range |
|---|---|---|
| `followups.day_<message key>` for each reminder of a series | 1, 3, 7 and so on | 1 to 60; a later reminder must have a later day than the one before it |
| `followups.data_stopped_hours` | 48 | 24 to 168 |
| `followups.sms_from_hour`, `followups.sms_until_hour` | 9, 21 | 0 to 23 and 1 to 24; from must be before until |

The setting is named after the message key, not after the day: `followups.day_unverified_3` is "the day of the
second reminder" even when it is moved to day 5. That keeps saved texts and the send log valid.

### What is deliberately not a setting

- The 48-hour window in which a due message may still go out (`Steps::WINDOW_HOURS`).
- Thresholds that protect against false alarms (Trackr: at least 50 requests in the last active week).
- The list of rules and each message's channels. These are code, covered by tests.
