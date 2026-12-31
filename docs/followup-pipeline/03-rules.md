# 3. Rules

Source in Trackr: `api/app/Services/FollowUps/` (`FollowUpRule.php`, `Due.php`, `Steps.php`, `Owners.php`,
`Timing.php`, `Messages.php`, `Rules/*.php`).

Rules are the part you rewrite for each product. Everything else in the module stays.

## The contract

```php
interface FollowUpRule
{
    /** @return iterable<Due> */
    public function due(CarbonInterface $now): iterable;
}

final class Due
{
    public function __construct(
        public readonly User $user,
        public readonly string $key,                 // the message
        public readonly string $scope = '',          // what it is about; '' = the account
        public readonly array $channels = ['email'], // 'email', 'sms' or both
        public readonly array $params = [],          // placeholder values; "url" is the button's link
        public readonly bool $urgent = false,        // service alert: ignores unsubscribe and quiet hours
    ) {}
}
```

A rule answers one question: who qualifies at this moment. It is asked every hour and keeps answering the
same people for as long as they qualify. It never sends, never reads the send log, and never looks at
unsubscribe, bounce or phone state. That split is what makes rules small (30 to 80 lines) and easy to test:
set up the facts, call `due($now)`, compare the list.

The runner is given the list of rule classes in one constant (`FollowUpRunner::RULES`). Adding a message
means adding a class to that list, a key to `Messages`, and texts.

## The timing window

```php
final class Steps
{
    public const WINDOW_HOURS = 48;

    /** Which reminder of a series is due: the latest one whose moment has come within the last 48 hours. */
    public static function due(CarbonInterface $since, array $days, CarbonInterface $now): ?string
    {
        arsort($days);
        foreach ($days as $key => $day) {
            if (self::within($since->copy()->addDays($day), $now)) {
                return $key;
            }
        }

        return null;
    }

    /** Whether $moment has come and is at most 48 hours old. */
    public static function within(CarbonInterface $moment, CarbonInterface $now): bool
    {
        return $moment->lte($now) && $now->lt($moment->copy()->addHours(self::WINDOW_HOURS));
    }
}
```

Every rule passes its trigger moment through `Steps`. A message is due from its moment for 48 hours and then
never. This one rule gives three things:

- **No backlog** on the day the system is switched on.
- **Room to wait**: an SMS held back at night, or a send that failed, is tried again for two days.
- **A series cannot double up**: of several reminders whose windows overlap, only the latest is due.

`$days` maps message key to day, read from settings by `Timing::days('unverified_1', 'unverified_3', ...)`.

## Scope: what "once" means

The send log is unique per user + key + scope + channel. The scope you choose decides how often a message can
repeat:

| You want | Scope | Example in Trackr |
|---|---|---|
| Once per person, ever | `''` | `unverified_1`, `no_container_4`, `away_3` |
| Once per thing | `"container:{id}"` | `awaiting_config_1` for each container |
| Once per incident | `"container:{id}:{timestamp of the last busy hour}"` | `data_stopped`: traffic that returns and stops again is a new incident |
| At most once a day per thing | `"domain:{id}:{Ymd of failing_since}"` | `domain_disconnected`: a record that keeps dropping alerts once a day |
| Once per billing period | `"sub:{id}:{period end timestamp}"`, `"workspace:{id}:{period start timestamp}"` | `payment_due`, `limit_reached` |

Put into the scope whatever identifies the occurrence. Never put the current time in it: the rule is asked
every hour and must produce the same scope each time for the same occurrence.

## The four patterns

Every rule in Trackr is one of these. A new product's rules will be too.

### A. Reminder series (onboarding)

"Something expected has not happened N days after a starting moment."

```php
class EmailUnverified implements FollowUpRule
{
    private const KEYS = ['unverified_1', 'unverified_3', 'unverified_7'];
    private const WITH_SMS = 'unverified_3';

    public function due(CarbonInterface $now): iterable
    {
        if (! Settings::get('signup.require_verification')) {
            return;                                           // the condition can no longer be met: say nothing
        }
        $days = Timing::days(...self::KEYS);
        $users = Owners::query()->whereNull('email_verified_at')
            ->where('created_at', '>', $now->copy()->subDays(max($days) + 3))   // bound the scan
            ->cursor();

        foreach ($users as $user) {
            $key = Steps::due($user->created_at, $days, $now);
            if ($key !== null) {
                yield new Due($user, $key,
                    channels: $key === self::WITH_SMS ? ['email', 'sms'] : ['email'],
                    params: ['url' => Links::app()]);
            }
        }
    }
}
```

Trackr's series: email not confirmed (days 1, 3, 7 from sign-up), no container yet (days 1, 4 from sign-up,
or from the day the email was confirmed when that came later), container waiting for its config (days 1, 3
from the container's creation, scope per container).

Choose the starting moment as "the moment the person became able to do the thing". Counting "no container"
from sign-up would remind someone on the day they finally confirmed their email.

For another product: "no project created", "no teammate invited", "integration not connected", "trial ends in
3 days" (count backwards from the end date instead of forwards).

### B. One-off state check

"The person is in a state right now that is worth one nudge."

Trackr: `away_3`: the person set a container up, has not opened the dashboard for 3 days, and none of their
containers has ever received a request. Sent once, empty scope. The moment is the last dashboard open (or the
last sign-in, or sign-up, whichever is known) plus 3 days, and it still goes through `Steps::within()`, so
someone who has been away for a month gets nothing when the system is switched on.

The rule leaves out people the series already cover (no container, or only unfinished ones), so nobody gets
two reminders about the same unfinished setup. When rules overlap, decide which one owns each state.

### C. Incident alert (health)

"Something that was working stopped." Uses a `failing_since`-style timestamp or a computed moment, an
incident scope, usually both channels, sometimes `urgent`.

Trackr: `domain_disconnected` (urgent) and `data_stopped`.

This pattern needs guards, because a false alarm costs more trust than a missed one. `data_stopped` is sent
only when all of these hold:

- the container is running, not paused or disabled;
- neither it nor its workspace is blocked for usage or suspended;
- none of its domains is failing or unrouted (that has its own alert);
- it was really in use: at least 50 requests in the 7 days before it went quiet;
- **the platform's own counting was working**: at least half of the hours in the silent period have a counted
  request from some customer. If not, the rule returns nothing for anyone.

Write the equivalent of that last guard for every alert that is derived from your own measurements.

### D. Billing or limit notice

"A period ended unpaid" or "the account hit its limit". Scope per period. In Trackr both are SMS only,
because the billing code already emails the invoice and the limit warning; a second email would repeat it.
`payment_due` covers only the gateways the app invoices itself; card gateways chase payments on their own.

## Who may be written to

```php
final class Owners
{
    public static function query(): Builder
    {
        return User::query()->where('is_admin', false)->whereNull('disabled_at')
            ->whereHas('ownedWorkspaces', fn (Builder $query) => $query->whereNull('suspended_at'));
    }

    public static function includes(?User $user): bool
    {
        return $user !== null && ! $user->is_admin && $user->disabled_at === null;
    }
}
```

Rules start from `Owners::query()` when they scan users, and call `Owners::includes($owner)` when they reach a
person through a resource. The runner calls `includes()` once more before sending. Decide for the new product:
who is the one person per account that gets these (owner, billing contact, creator), and who never does (staff,
disabled users, members, suspended accounts).

A person who owns two accounts gets an account-level message once (empty scope) and a resource-level message
once per resource.

## Writing a rule: checklist

1. Name the trigger moment. If the product does not store it, add the column first.
2. Pick the pattern and the scope.
3. Bound the query by time (`where created_at > now - (last day + 3 days)`) and stream it (`cursor()`,
   `lazyById(200)`), so the hourly run stays cheap as the user table grows.
4. Eager-load what you read in the loop (`with('workspace.owner')`).
5. Return early when the condition can no longer apply (a feature switched off).
6. Pass the moment through `Steps::due()` or `Steps::within()`.
7. Put only plain values in `params`. `url` is the button's link; the rest fill `:placeholders` in the texts.
8. Add the key to `Messages::CHANNELS`, `PLACEHOLDERS` and `LABELS`, add default texts in every language, add
   a `followups.day_<key>` setting if it is a timed reminder.
9. Test: due at the moment, not due before it, not due 48 hours after it, not due for staff or a suspended
   account, the scope repeats or does not repeat as intended, and each guard.

## The message registry

`Messages` is the one list of every message: its channels, the placeholders its texts may use, its label in
the admin panel, and whether it is urgent. The admin text editor, the previews and the validation all read it,
so a message added there appears everywhere without further wiring.

```php
public const CHANNELS = [
    'unverified_1' => ['email'],
    'unverified_3' => ['email', 'sms'],
    'domain_disconnected' => ['email', 'sms'],
    'payment_due' => ['sms'],
    // ...
];
public const PLACEHOLDERS = [
    'awaiting_config_3' => ['container', 'days'],
    'domain_disconnected' => ['host', 'container'],
    // ...
];
public const URGENT = ['domain_disconnected'];
```
