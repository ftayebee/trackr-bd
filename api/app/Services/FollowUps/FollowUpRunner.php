<?php

namespace App\Services\FollowUps;

use App\Notifications\FollowUpMail;
use App\Services\FollowUps\Rules\AwaitingConfig;
use App\Services\FollowUps\Rules\Away;
use App\Services\FollowUps\Rules\DataStopped;
use App\Services\FollowUps\Rules\DomainDisconnected;
use App\Services\FollowUps\Rules\EmailUnverified;
use App\Services\FollowUps\Rules\LimitReached;
use App\Services\FollowUps\Rules\NoContainer;
use App\Services\FollowUps\Rules\PaymentDue;
use App\Services\Sms\SmsSender;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Sends the follow-up emails and SMS that are due (followups:run, every hour). Each rule says who qualifies;
 * this decides whether the person may be written to, claims a row in the send log so the message can never go
 * twice, and sends it. In test mode everything goes to the test address or number instead of the customer.
 */
class FollowUpRunner
{
    private const SMS_TIMEZONE = 'Asia/Dhaka';

    /** @var list<class-string<FollowUpRule>> */
    public const RULES = [
        EmailUnverified::class,
        NoContainer::class,
        AwaitingConfig::class,
        Away::class,
        DomainDisconnected::class,
        DataStopped::class,
        PaymentDue::class,
        LimitReached::class,
    ];

    /** @param  list<FollowUpRule>|null  $rules  null = every rule in RULES */
    public function __construct(private readonly SmsSender $sms, private readonly ?array $rules = null) {}

    /**
     * @param  bool  $dryRun  list what would be sent, send and log nothing (works while switched off, too)
     * @return list<array{email: string, key: string, scope: string, channel: string, outcome: string}>
     */
    public function run(?CarbonInterface $now = null, bool $dryRun = false): array
    {
        if (! $dryRun && ! Settings::get('followups.enabled')) {
            return [];
        }
        $now ??= now();
        $test = (bool) Settings::get('followups.test_mode');

        $rows = [];
        foreach ($this->rules ?? array_map(fn (string $rule) => app($rule), self::RULES) as $rule) {
            // One rule that breaks must not stop the others this hour.
            try {
                foreach ($rule->due($now) as $due) {
                    foreach ($due->channels as $channel) {
                        $rows[] = [
                            'email' => $due->user->email, 'key' => $due->key, 'scope' => $due->scope, 'channel' => $channel,
                            'outcome' => $this->deliver($due, $channel, $test, $dryRun, $now),
                        ];
                    }
                }
            } catch (Throwable $e) {
                Log::error('Follow-up rule failed', ['rule' => $rule::class, 'error' => $e->getMessage()]);
            }
        }

        return $rows;
    }

    private function deliver(Due $due, string $channel, bool $test, bool $dryRun, CarbonInterface $now): string
    {
        if (! Owners::includes($due->user) || ! $this->mayReceive($due, $channel)) {
            return 'no consent';
        }
        if ($channel === 'sms' && ! $due->urgent && ! $this->daytime($now)) {
            return 'quiet hours';
        }

        $log = ['user_id' => $due->user->id, 'key' => $due->key, 'scope' => $due->scope, 'channel' => $channel, 'test' => $test];
        if ($dryRun) {
            return DB::table('followup_sends')->where($log)->exists() ? 'already sent' : 'would send';
        }

        $target = match (true) {
            $test => (string) Settings::get($channel === 'email' ? 'followups.test_email' : 'followups.test_phone'),
            $channel === 'email' => $due->user->email,
            default => (string) $due->user->phone,
        };
        if ($target === '') {
            return 'no test target';
        }

        try {
            $id = DB::table('followup_sends')->insertGetId($log + ['sent_at' => $now]);
        } catch (UniqueConstraintViolationException) {
            return 'already sent';
        }

        // Whatever goes wrong, the claim is given back: the next run tries again while the message is still due.
        try {
            $channel === 'email' ? $this->email($due, $target, $test, $id) : $this->text($due, $target, $test);
        } catch (Throwable $e) {
            DB::table('followup_sends')->where('id', $id)->delete();
            Log::warning('Follow-up not sent', ['key' => $due->key, 'channel' => $channel, 'user_id' => $due->user->id, 'error' => $e->getMessage()]);

            return 'failed';
        }

        return 'sent';
    }

    /**
     * SMS that can wait go out in the daytime in Bangladesh, 09:00 to 21:00 unless the admin panel says otherwise;
     * the 48-hour window leaves room for that.
     */
    private function daytime(CarbonInterface $now): bool
    {
        $hour = $now->copy()->setTimezone(self::SMS_TIMEZONE)->hour;

        [$from, $until] = Timing::smsHours();

        return $hour >= $from && $hour < $until;
    }

    /** Email stops for an unsubscribed user unless the message is urgent, and always for a dead address. */
    private function mayReceive(Due $due, string $channel): bool
    {
        $user = $due->user;

        return $channel === 'email'
            ? $user->email_bounced_at === null && ($due->urgent || $user->unsubscribed_at === null)
            : $user->canReceiveSms();
    }

    /** Queued: if every retry fails, FollowUpMail::failed() gives the claim back. */
    private function email(Due $due, string $target, bool $test, int $id): void
    {
        $mail = new FollowUpMail($due->user, $due->key, $due->params, $test, $due->urgent, $id);
        $test ? Notification::route('mail', $target)->notify($mail) : $due->user->notify($mail);
    }

    /**
     * The idempotency key is the same on every try of the same message: when a try timed out after the provider
     * had accepted it, the retry does not reach the customer a second time.
     */
    private function text(Due $due, string $target, bool $test): void
    {
        $message = Texts::line($due->key, 'sms', $due->user->followUpLocale(), $due->params + ['site' => Links::site()]);
        $key = 'followup-'.substr(hash('sha256', implode('|', [$due->user->id, $due->key, $due->scope, (int) $test])), 0, 32);

        $this->sms->send($target, $message, $key);
    }
}
