<?php

namespace App\Services\FollowUps\Rules;

use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Owners;
use App\Services\FollowUps\Steps;
use App\Support\Settings;
use Carbon\CarbonInterface;

/** Signed up but never confirmed the email address, while confirming is required: reminders on days 1, 3 and 7. */
class EmailUnverified implements FollowUpRule
{
    private const DAYS = [1, 3, 7];

    /** The day that also sends an SMS, for people whose inbox the emails never reached. */
    private const SMS_DAY = 3;

    public function due(CarbonInterface $now): iterable
    {
        if (! Settings::get('signup.require_verification')) {
            return;
        }

        $users = Owners::query()->whereNull('email_verified_at')
            ->where('created_at', '>', $now->copy()->subDays(max(self::DAYS) + 3))
            ->cursor();
        foreach ($users as $user) {
            $day = Steps::due($user->created_at, self::DAYS, $now);
            if ($day !== null) {
                yield new Due($user, "unverified_{$day}",
                    channels: $day === self::SMS_DAY ? ['email', 'sms'] : ['email'],
                    params: ['url' => Links::app()]);
            }
        }
    }
}
