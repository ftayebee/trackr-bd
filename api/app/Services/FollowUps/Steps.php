<?php

namespace App\Services\FollowUps;

use Carbon\CarbonInterface;

/**
 * Timing shared by every rule. A message is due from its moment for 48 hours and then never: when follow-ups
 * are switched on, or after the scheduler was down, nobody gets a reminder that is days late.
 */
final class Steps
{
    public const WINDOW_HOURS = 48;

    /**
     * Which reminder of a series is due: the latest one whose moment has come within the last 48 hours.
     *
     * @param  array<string, int>  $days  message key => days after $since on which that reminder goes out
     */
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
