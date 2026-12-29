<?php

namespace App\Services\FollowUps\Rules;

use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Owners;
use App\Services\FollowUps\Steps;
use App\Services\FollowUps\Timing;
use App\Support\Settings;
use Carbon\CarbonInterface;

/**
 * Signed up but never confirmed the email address, while confirming is required: three reminders, on days 1, 3
 * and 7 unless the admin panel says otherwise.
 */
class EmailUnverified implements FollowUpRule
{
    private const KEYS = ['unverified_1', 'unverified_3', 'unverified_7'];

    /** The reminder that also sends an SMS, for people whose inbox the emails never reached. */
    private const WITH_SMS = 'unverified_3';

    public function due(CarbonInterface $now): iterable
    {
        if (! Settings::get('signup.require_verification')) {
            return;
        }

        $days = Timing::days(...self::KEYS);
        $users = Owners::query()->whereNull('email_verified_at')
            ->where('created_at', '>', $now->copy()->subDays(max($days) + 3))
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
