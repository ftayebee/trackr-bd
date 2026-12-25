<?php

namespace App\Services\Usage;

use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Request limits are monthly on every plan. A paying account's month starts on its
 * subscription's day of month (clamped to short months), annual plans included; Free and
 * comped accounts use the calendar month in UTC.
 */
class UsageWindow
{
    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} [start, end) */
    public static function for(Workspace $workspace, CarbonInterface $now): array
    {
        $now = CarbonImmutable::instance($now)->utc();
        $anchor = self::anchorOf($workspace);
        if (! $anchor) {
            $start = $now->startOfMonth();

            return [$start, $start->addMonthNoOverflow()];
        }

        $day = (int) $anchor->utc()->day;
        $start = self::anchor($now->year, $now->month, $day);
        if ($start->gt($now)) {
            $prev = $now->startOfMonth()->subMonthNoOverflow();
            $start = self::anchor($prev->year, $prev->month, $day);
        }
        $next = $start->startOfMonth()->addMonthNoOverflow();

        return [$start, self::anchor($next->year, $next->month, $day)];
    }

    /** When the account's Paddle subscription started; Free, comped and taka-paid accounts use the calendar month. */
    private static function anchorOf(Workspace $workspace): ?CarbonInterface
    {
        $sub = $workspace->comped_plan_id ? null : $workspace->liveSubscription();

        return $sub && in_array($sub->status, ['active', 'trialing', 'past_due'], true) ? $sub->created_at : null;
    }

    private static function anchor(int $year, int $month, int $day): CarbonImmutable
    {
        $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'UTC');

        return $first->setDay(min($day, $first->daysInMonth));
    }
}
