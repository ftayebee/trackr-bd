<?php

namespace App\Support;

/**
 * How long a plan is paid for. Taka plans come in 1, 3, 6 and 12 months: each longer period costs the plan's monthly
 * taka price × months, less the discount the admin sets on Settings → Billing, in whole taka. USD (Paddle, Stripe)
 * stays monthly or yearly, and can be switched off as a whole.
 */
class BillingPeriods
{
    /** @var array<string, int> interval => months */
    public const MONTHS = ['month' => 1, 'quarter' => 3, 'half' => 6, 'year' => 12];

    public const ALL = ['month', 'quarter', 'half', 'year'];

    /** What the USD gateways can bill. */
    public const USD = ['month', 'year'];

    /** The periods the admin can switch off and discount (monthly is always offered, at full price). */
    public const DISCOUNTED = ['quarter', 'half', 'year'];

    /** @return array<string, array> Settings registry entries */
    public static function settingDefinitions(): array
    {
        $defs = ['billing.usd_enabled' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']]];
        foreach (['quarter' => 5, 'half' => 10, 'year' => 17] as $interval => $discount) {
            $defs["billing.periods.{$interval}.enabled"] = ['type' => 'bool', 'default' => true, 'rules' => ['boolean']];
            $defs["billing.periods.{$interval}.discount"] = ['type' => 'int', 'default' => $discount, 'rules' => ['integer', 'between:0,90']];
        }

        return $defs;
    }

    public static function usdEnabled(): bool
    {
        return (bool) Settings::get('billing.usd_enabled');
    }

    /** @return list<string> the periods on offer for taka, shortest first */
    public static function enabled(): array
    {
        return array_values(array_filter(self::ALL, fn ($i) => $i === 'month' || Settings::get("billing.periods.{$i}.enabled")));
    }

    public static function months(string $interval): int
    {
        return self::MONTHS[$interval] ?? throw new \InvalidArgumentException("Unknown billing period: {$interval}");
    }

    /** Percent off for paying this period upfront; 0 for monthly. */
    public static function discount(string $interval): int
    {
        return $interval === 'month' ? 0 : (int) Settings::get("billing.periods.{$interval}.discount");
    }

    /** The taka price of a period in poisha, from the monthly price in poisha, rounded to whole taka. */
    public static function takaPoisha(int $monthPoisha, string $interval): int
    {
        $taka = $monthPoisha / 100 * self::months($interval) * (100 - self::discount($interval)) / 100;

        return (int) round($taka) * 100;
    }

    /** @return list<array{interval: string, months: int, discount: int}> */
    public static function forPublic(): array
    {
        return array_map(fn ($i) => ['interval' => $i, 'months' => self::months($i), 'discount' => self::discount($i)], self::enabled());
    }

    /** For invoices and emails: "monthly", "every 3 months", "every 6 months", "yearly". */
    public static function label(string $interval): string
    {
        return match ($interval) {
            'month' => 'monthly',
            'year' => 'yearly',
            default => 'every '.self::months($interval).' months',
        };
    }
}
