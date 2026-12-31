# 1. The pipeline

Source in Trackr: `api/app/Services/FollowUps/FollowUpRunner.php`, `api/app/Console/Commands/RunFollowUps.php`,
`api/routes/console.php`.

## The hourly run

The scheduler runs one command every hour, never two at once:

```php
Schedule::command('followups:run')->hourly()->withoutOverlapping();
```

The command calls the runner. The runner does this, in this order:

1. **Master switch.** If `followups.enabled` is off, return at once. (A dry run works while switched off.)
2. **Read test mode** once for the whole run.
3. **Ask each rule** for the people who are due. A rule is wrapped in a try/catch: if it throws, the error is
   logged and the next rule still runs.
4. **For each `Due` and each of its channels**, decide and deliver (next section).
5. **Return one row per decision**: email, message key, scope, channel, outcome. The command prints them as a
   table, which is the run's report.

## One delivery, step by step

```php
private function deliver(Due $due, string $channel, bool $test, bool $dryRun, CarbonInterface $now): string
{
    // 1. Consent, checked here and nowhere else.
    if (! Owners::includes($due->user) || ! $this->mayReceive($due, $channel)) {
        return 'no consent';
    }
    // 2. An SMS that can wait is not sent at night. The 48-hour window leaves room to wait.
    if ($channel === 'sms' && ! $due->urgent && ! $this->daytime($now)) {
        return 'quiet hours';
    }

    $log = ['user_id' => $due->user->id, 'key' => $due->key, 'scope' => $due->scope, 'channel' => $channel, 'test' => $test];
    // 3. A dry run stops here: it only reports.
    if ($dryRun) {
        return DB::table('followup_sends')->where($log)->exists() ? 'already sent' : 'would send';
    }

    // 4. Test mode swaps the target. No test target set means nothing is sent or logged.
    $target = match (true) {
        $test => (string) Settings::get($channel === 'email' ? 'followups.test_email' : 'followups.test_phone'),
        $channel === 'email' => $due->user->email,
        default => (string) $due->user->phone,
    };
    if ($target === '') {
        return 'no test target';
    }

    // 5. Claim. The unique index is the guarantee, not a "was it sent?" query before it.
    try {
        $id = DB::table('followup_sends')->insertGetId($log + ['sent_at' => $now]);
    } catch (UniqueConstraintViolationException) {
        return 'already sent';
    }

    // 6. Send. Whatever goes wrong, the claim is given back so the next run tries again.
    try {
        $channel === 'email' ? $this->email($due, $target, $test, $id) : $this->text($due, $target, $test);
    } catch (Throwable $e) {
        DB::table('followup_sends')->where('id', $id)->delete();
        Log::warning('Follow-up not sent', ['key' => $due->key, 'channel' => $channel, 'user_id' => $due->user->id, 'error' => $e->getMessage()]);

        return 'failed';
    }

    return 'sent';
}
```

The order matters:

- **Consent before the claim.** Someone who confirms their phone number an hour from now must still be able to
  get an SMS that is still due; a row claimed while they could not receive it would block it.
- **Quiet hours before the claim**, for the same reason: the SMS must stay unclaimed so the next run inside
  the allowed hours sends it.
- **Claim before send.** Two runs that overlap, or a rule that reports the same person twice, cannot both send.
- **Give the claim back on failure.** Otherwise a provider outage would silently swallow the message.

## Outcomes

| Outcome | Meaning | What happens next hour |
|---|---|---|
| `sent` | Handed to the mail queue or accepted by the SMS provider | Rule may report it again; the claim answers `already sent` |
| `already sent` | A row for user + key + scope + channel + test flag exists | Same |
| `no consent` | Staff, disabled, unsubscribed (and not urgent), bounced, or no confirmed phone with the SMS box | Tried again while the message is still due |
| `quiet hours` | SMS that can wait, outside the allowed hours | Tried again; sent in the first run inside the hours |
| `no test target` | Test mode is on and no test address or number is saved | Nothing sent, nothing logged |
| `failed` | The send threw; the claim was deleted | Tried again while still due |
| `would send` | Dry run only | Nothing was sent or logged |

## Email is queued, so failure has a second path

The runner hands the email to the queue and returns `sent`. The email class retries on failure (in Trackr:
9 tries over several hours). If every retry fails, the queue calls the email's `failed()` method, which
deletes the send-log row by the id it was given:

```php
public function failed(?Throwable $exception = null): void
{
    if ($this->sendId !== null) {
        DB::table('followup_sends')->where('id', $this->sendId)->delete();
    }
}
```

So "sent" in the report means "handed over". The send log is only final once the mail left or every retry
failed. This is why the email class carries `sendId`.

SMS is sent inline (one HTTP call with a 10-second timeout), so its failure is caught in step 6.

## The loops around the run

The hourly run only reads. These other parts write the facts it reads:

| Fact the rules or the consent check need | Written by |
|---|---|
| Sign-up time, email confirmed or not | Registration and email confirmation |
| Last time the dashboard was opened (`last_seen_at`) | A middleware on signed-in API routes, at most one write every 5 minutes |
| A resource was created, finished setup, got its first request | The product's own code |
| A connected domain stopped resolving (`failing_since`) | An hourly health check command: two failed checks in a row set it, one good check clears it |
| Usage per resource per hour | The product's usage rollup |
| Subscription is past due, account is blocked for the month | Billing and limit enforcement |
| Unsubscribed (`unsubscribed_at`) | The unsubscribe page, or a spam complaint from the mail provider's webhook |
| Address is dead (`email_bounced_at`) | A permanent bounce from the mail provider's webhook; cleared when the email address changes |
| Phone confirmed, SMS box ticked | The phone verification flow on sign-up and the account page |
| Language | The account page |

When porting, list these for the new product before writing any rule. A rule can only be as good as the fact
it reads: if the product does not record when a resource was last used, the "stopped working" alert cannot
exist yet.

## Dry run

```
php artisan followups:run --dry-run
```

Prints the same table with `would send` or `already sent` and changes nothing. It works while the master
switch is off, which makes it the first thing to run after deploying to a new product: it shows who would be
written to before anything can go out.

## Running several times is safe

Every step is idempotent. Running the command twice in a row sends nothing new the second time. Running it
after the scheduler was down for days sends only what became due in the last 48 hours.
