<?php

namespace App\Services;

use App\Models\User;
use App\Services\Sms\SmsFailed;
use App\Services\Sms\SmsSender;
use App\Support\PhoneNumber;
use App\Support\PlatformEvents;
use App\Support\Settings;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Confirms a mobile number with a 6-digit SMS code before it is saved, so a mistyped number never gets another
 * person's messages. Every code costs money, so requests are limited per user, per number and per IP address.
 */
class PhoneVerifier
{
    public const EXPIRES_MINUTES = 10;

    public const MAX_TRIES = 5;

    /** Rate-limiter key counting every code sent today, by anyone. */
    private const ALL = 'phone-code:all';

    private const DAY = 86400;

    public function __construct(private readonly SmsSender $sms) {}

    /**
     * Text a code to the number and keep it pending for this user.
     *
     * @return string the number in its stored form
     *
     * @throws ValidationException a number we cannot text, or one confirmed on another account
     * @throws ThrottleRequestsException too many codes requested
     * @throws SmsFailed the provider did not take the message; nothing stays pending
     */
    public function request(User $user, string $phone, ?string $ip): string
    {
        $number = PhoneNumber::normalize($phone);
        if ($number === null) {
            throw ValidationException::withMessages(['phone' => 'Enter a Bangladeshi mobile number, like 01712345678.']);
        }
        if (User::where('phone', $number)->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['phone' => 'This number is already used on another account.']);
        }

        $limits = [
            "phone-code:user-minute:{$user->id}" => [1, 60],
            "phone-code:user-day:{$user->id}" => [5, self::DAY],
            "phone-code:number:{$number}" => [3, self::DAY],
            // Every sign-up is a new user and attackers have many addresses: this bounds what all of them can cost.
            self::ALL => [max(1, Settings::get('followups.sms_daily_codes')), self::DAY],
        ] + ($ip ? ["phone-code:ip:{$ip}" => [10, self::DAY]] : []);
        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                if ($key === self::ALL && Cache::add('phone-code:all-alerted', true, self::DAY)) {
                    PlatformEvents::fire('sms.code_limit', ['summary' => "The daily limit of {$max} SMS codes was reached. No more codes are sent today."]);
                }
                throw new ThrottleRequestsException('Too many codes requested. Try again later.');
            }
        }
        foreach ($limits as $key => [, $seconds]) {
            RateLimiter::hit($key, $seconds);
        }

        $code = (string) random_int(100000, 999999);
        DB::table('phone_verifications')->updateOrInsert(['user_id' => $user->id], [
            'phone' => $number,
            'code_hash' => $this->hash($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::EXPIRES_MINUTES),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $attempt = RateLimiter::attempts("phone-code:user-day:{$user->id}");
            $this->sms->send($number, "Your Trackr BD code is {$code}", "phone-check-{$user->id}-{$attempt}");
        } catch (SmsFailed $e) {
            DB::table('phone_verifications')->where('user_id', $user->id)->delete();
            throw $e;
        }

        return $number;
    }

    /** Save the pending number if the code is right. A wrong code counts; the fifth one cancels the request. */
    public function confirm(User $user, string $code): bool
    {
        $pending = DB::table('phone_verifications')->where('user_id', $user->id)->where('expires_at', '>', now())->first();
        if (! $pending) {
            return false;
        }

        if (! hash_equals($pending->code_hash, $this->hash(trim($code)))) {
            $pending->attempts + 1 >= self::MAX_TRIES
                ? DB::table('phone_verifications')->where('id', $pending->id)->delete()
                : DB::table('phone_verifications')->where('id', $pending->id)->increment('attempts');

            return false;
        }

        DB::table('phone_verifications')->where('id', $pending->id)->delete();
        // Someone else may have confirmed the same number while this code was on its way.
        if (User::where('phone', $pending->phone)->whereKeyNot($user->id)->exists()) {
            return false;
        }
        $user->forceFill(['phone' => $pending->phone, 'phone_verified_at' => now()])->save();

        return true;
    }

    /** The number still waiting for its code, if any. */
    public static function pendingFor(User $user): ?string
    {
        return DB::table('phone_verifications')->where('user_id', $user->id)->where('expires_at', '>', now())->value('phone');
    }

    /** Forget the user's number, confirmed or pending. */
    public function remove(User $user): void
    {
        DB::table('phone_verifications')->where('user_id', $user->id)->delete();
        $user->forceFill(['phone' => null, 'phone_verified_at' => null])->save();
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
