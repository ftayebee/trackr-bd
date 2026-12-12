<?php

namespace App\Services\Usage;

use App\Models\Container;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Request limits are monthly on every plan. A paying container's month starts on its
 * subscription's day of month (clamped to short months), annual plans included; Free and
 * comped containers use the calendar month in UTC.
 */
class UsageWindow
{
    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} [start, end) */
    public static function for(Container $container, CarbonInterface $now): array
    {
        $now = CarbonImmutable::instance($now)->utc();
        $sub = $container->comped_plan_id ? null : $container->liveSubscription();
        if (! $sub || ! in_array($sub->status, ['active', 'trialing', 'past_due'], true)) {
            $start = $now->startOfMonth();

            return [$start, $start->addMonthNoOverflow()];
        }

        $day = (int) $sub->created_at->utc()->day;
        $start = self::anchor($now->year, $now->month, $day);
        if ($start->gt($now)) {
            $prev = $now->startOfMonth()->subMonthNoOverflow();
            $start = self::anchor($prev->year, $prev->month, $day);
        }
        $next = $start->startOfMonth()->addMonthNoOverflow();

        return [$start, self::anchor($next->year, $next->month, $day)];
    }

    private static function anchor(int $year, int $month, int $day): CarbonImmutable
    {
        $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'UTC');

        return $first->setDay(min($day, $first->daysInMonth));
    }
}
