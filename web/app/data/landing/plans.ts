export type PlanCode = 'free' | 'pro' | 'plus' | 'business'

export interface PlanInfo {
  code: PlanCode
  /** Product name, the same in every language. The blurb is per language: plans.blurbs.<code>. */
  name: string
  requests: number
  /** Custom domains per container (plans are per container). */
  domains: number
  logsDays: number | null
  /** List price in whole taka, the headline price (the seeder's price_bdt_*, which is in poisha). */
  bdtMonth: number
  bdtYear: number
  /** Card price in US dollars (Paddle), shown smaller (the seeder's prices, in cents). */
  usdMonth: number
  usdYear: number
  /** Shown as "Most popular". */
  featured?: boolean
}

// Limits and prices mirror api/database/seeders/CatalogSeeder.php (tests/unit/plans-price.test.ts checks them).
// Yearly is 10x monthly: two months free.
export const PLANS: PlanInfo[] = [
  { code: 'free', name: 'Free', requests: 10_000, domains: 1, logsDays: null, bdtMonth: 0, bdtYear: 0, usdMonth: 0, usdYear: 0 },
  { code: 'pro', name: 'Pro', requests: 300_000, domains: 1, logsDays: 3, bdtMonth: 999, bdtYear: 9_990, usdMonth: 9, usdYear: 90 },
  { code: 'plus', name: 'Plus', requests: 1_000_000, domains: 3, logsDays: 7, bdtMonth: 1_999, bdtYear: 19_990, usdMonth: 19, usdYear: 190, featured: true },
  { code: 'business', name: 'Business', requests: 5_000_000, domains: 5, logsDays: 30, bdtMonth: 4_999, bdtYear: 49_990, usdMonth: 49, usdYear: 490 },
]

/** Not a plan you can buy: a card with a starting price and a contact link. */
export const ENTERPRISE = { fromBdt: 14_999, requests: 10_000_000 }

export type Currency = 'BDT' | 'USD'
export type BillingPeriod = 'month' | 'year'

/**
 * Prices per plan code from GET /api/v1/plans, in whole taka and whole dollars. Null where the API has none,
 * so the list price stays.
 */
export type CatalogPrices = Record<string, {
  bdt: { month: number | null, year: number | null }
  usd: { month: number | null, year: number | null }
}>

export interface ShownPrice {
  /** The headline: the monthly price, or the yearly price divided by 12. */
  perMonth: string
  /** The yearly total under the headline; null by the month and for Free. */
  billedYearly: string | null
  /** Price per 1,000 requests at the headline price; null for Free. */
  per1k: string | null
}

const grouped = new Intl.NumberFormat('en-US')

/** ৳ in whole taka; $ in whole dollars, with cents only when there are any. Latin digits in every language. */
function money(currency: Currency, n: number): string {
  if (currency === 'BDT') return `৳${grouped.format(Math.round(n))}`
  const cents = Math.round(n * 100) / 100
  return Number.isInteger(cents) ? `$${grouped.format(cents)}` : `$${cents.toFixed(2)}`
}

/**
 * A plan card's price for the chosen currency and billing period. The page is built with the list prices; once the
 * price list loads, its figures win (an admin's change shows, matching the plan picker and checkout).
 */
export function shownPrice(p: PlanInfo, currency: Currency, period: BillingPeriod, catalog?: CatalogPrices): ShownPrice {
  const live = catalog?.[p.code]?.[currency === 'BDT' ? 'bdt' : 'usd']
  const list = currency === 'BDT' ? { month: p.bdtMonth, year: p.bdtYear } : { month: p.usdMonth, year: p.usdYear }
  const amount = live?.[period] ?? list[period]
  if (!amount) return { perMonth: money(currency, 0), billedYearly: null, per1k: null }

  // Per 1k is worked out from the headline as shown (whole taka, or dollars to the cent) so the two agree.
  const perMonth = period === 'year' ? amount / 12 : amount
  const shown = currency === 'BDT' ? Math.round(perMonth) : Math.round(perMonth * 100) / 100
  const per1k = shown / (p.requests / 1000)

  return {
    perMonth: money(currency, perMonth),
    billedYearly: period === 'year' ? money(currency, amount) : null,
    per1k: currency === 'BDT' ? `৳${per1k.toFixed(2)}` : `$${per1k.toFixed(3)}`,
  }
}

/** The yearly saving to advertise: the smallest across paid plans and both currencies, so no plan falls short. */
export function yearlySavingPercent(plans: PlanInfo[] = PLANS): number {
  const savings = plans
    .flatMap(p => [[p.bdtMonth, p.bdtYear], [p.usdMonth, p.usdYear]])
    .filter(([month]) => month! > 0)
    .map(([month, year]) => Math.round((1 - year! / (month! * 12)) * 100))
  return savings.length ? Math.min(...savings) : 0
}

/** 10000 → "10k", 500000 → "500k", 5000000 → "5M". Latin digits in every language. */
export function shortCount(n: number): string {
  if (n >= 1_000_000) return `${n / 1_000_000}M`
  if (n >= 1_000) return `${n / 1_000}k`
  return String(n)
}
