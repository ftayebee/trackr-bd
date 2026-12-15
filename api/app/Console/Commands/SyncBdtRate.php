<?php

namespace App\Console\Commands;

use App\Support\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Keeps billing.bdt_per_usd (the display-only taka shown beside USD) at the day's market rate.
 * Two free, keyless daily feeds; the first that answers with a sensible rate wins. When none
 * does, the old rate stays. Nobody is charged at this rate.
 */
#[Signature('billing:bdt-rate')]
#[Description('Update the display BDT-per-USD rate from a daily market feed')]
class SyncBdtRate extends Command
{
    /** A taka rate outside this range is a broken feed, not the market. */
    private const MIN = 50.0;

    private const MAX = 500.0;

    public function handle(): int
    {
        if (! Settings::get('billing.bdt_rate_auto')) {
            $this->info('Automatic BDT rate updates are off.');

            return self::SUCCESS;
        }

        foreach ($this->sources() as $source => $fetch) {
            $rate = rescue($fetch, null, false);
            if (is_numeric($rate) && $rate >= self::MIN && $rate <= self::MAX) {
                $rate = round((float) $rate, 2);
                Settings::put('billing.bdt_per_usd', $rate);
                Settings::put('billing.bdt_rate_updated_at', now()->toIso8601String());
                Settings::put('billing.bdt_rate_source', $source);
                $this->info("1 USD = {$rate} BDT ({$source}).");

                return self::SUCCESS;
            }
        }

        $this->warn('No rate source gave a usable BDT rate; kept '.Settings::get('billing.bdt_per_usd').'.');

        return self::FAILURE;
    }

    /** @return array<string, \Closure(): mixed> */
    private function sources(): array
    {
        return [
            'open.er-api.com' => fn () => Http::timeout(10)->get('https://open.er-api.com/v6/latest/USD')
                ->throw()->json('rates.BDT'),
            'currency-api' => fn () => Http::timeout(10)->get('https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/usd.json')
                ->throw()->json('usd.bdt'),
        ];
    }
}
