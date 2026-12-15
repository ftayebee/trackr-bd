/**
 * How long a plan is paid for. Mirrors api/app/Support/BillingPeriods.php: taka periods cost the monthly price ×
 * months less the period's discount (set on Admin → Settings → Billing), in whole taka; USD is monthly or yearly.
 */
export type BillingPeriod = 'month' | 'quarter' | 'half' | 'year'

export interface PeriodInfo { interval: BillingPeriod, months: number, discount: number }

/** The API's defaults, used until GET /api/v1/platform answers (and on the server-built page). */
export const DEFAULT_PERIODS: PeriodInfo[] = [
  { interval: 'month', months: 1, discount: 0 },
  { interval: 'quarter', months: 3, discount: 5 },
  { interval: 'half', months: 6, discount: 10 },
  { interval: 'year', months: 12, discount: 17 },
]

const USD: BillingPeriod[] = ['month', 'year']
const MONTHS: Record<BillingPeriod, number> = { month: 1, quarter: 3, half: 6, year: 12 }

/** Whole taka for a period, from the monthly taka price. */
export function takaFor(monthly: number, period: PeriodInfo): number {
  return Math.round(monthly * period.months * (100 - period.discount) / 100)
}

/** The periods to offer in a currency: taka gets what the admin has on; USD only monthly and yearly. */
export function periodsFor(currency: 'BDT' | 'USD', taka: PeriodInfo[] | undefined): PeriodInfo[] {
  const on = taka?.length ? taka : DEFAULT_PERIODS
  return currency === 'BDT' ? on : USD.map(interval => ({ interval, months: MONTHS[interval], discount: 0 }))
}

/** The period if it is still offered, otherwise monthly (always offered): for a stored choice or subscription. */
export function fitPeriod(interval: BillingPeriod, offered: PeriodInfo[]): BillingPeriod {
  return offered.some(p => p.interval === interval) ? interval : 'month'
}

/** For switches: "Monthly", "3 months", "6 months", "Yearly". */
export function periodLabel(i: BillingPeriod): string {
  return i === 'month' ? 'Monthly' : i === 'year' ? 'Yearly' : `${MONTHS[i]} months`
}

/** After a price: "/ month", "/ 3 months", "/ 6 months", "/ year". */
export function perPeriod(i: BillingPeriod): string {
  return i === 'month' || i === 'year' ? i : `${MONTHS[i]} months`
}

export function monthsOf(i: BillingPeriod): number {
  return MONTHS[i]
}
