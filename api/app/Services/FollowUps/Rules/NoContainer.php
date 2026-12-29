<?php

namespace App\Services\FollowUps\Rules;

use App\Services\FollowUps\Due;
use App\Services\FollowUps\FollowUpRule;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Owners;
use App\Services\FollowUps\Steps;
use Carbon\CarbonInterface;

/**
 * The account can create containers but never has: reminders 1 and 4 days after it became able to (sign-up,
 * or the day the email was confirmed when that came later). A container that was deleted still counts.
 */
class NoContainer implements FollowUpRule
{
    private const DAYS = [1, 4];

    public function due(CarbonInterface $now): iterable
    {
        $cutoff = $now->copy()->subDays(max(self::DAYS) + 3);

        $users = Owners::verified()
            ->where(fn ($query) => $query->where('created_at', '>', $cutoff)->orWhere('email_verified_at', '>', $cutoff))
            ->whereDoesntHave('ownedWorkspaces.containers', fn ($query) => $query->withTrashed())
            ->cursor();
        foreach ($users as $user) {
            $since = $user->email_verified_at?->gt($user->created_at) ? $user->email_verified_at : $user->created_at;
            $day = Steps::due($since, self::DAYS, $now);
            if ($day !== null) {
                yield new Due($user, "no_container_{$day}", params: ['url' => Links::app('/containers/new')]);
            }
        }
    }
}
