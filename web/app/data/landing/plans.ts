import { DEFAULT_PERIODS, monthsOf, takaFor, type BillingPeriod, type PeriodInfo } from '~/utils/billing-periods'

/** A plan's code. The built-in lineup is free, pro, plus and business; an admin can add more (Admin → Plans). */
export type PlanCode = string

export interface PlanInfo {
  code: PlanCode
  /** Product name, the same in every language. The blurb is per language: plans.blurbs.<code>. */
  name: string
  requests: number
  /** Custom domains per container. */
  domains: number
  /** Containers the plan covers (a plan is per account); null: unlimited. */
  containers?: number | null
  logsDays: number | null
  /** Monthly list price in whole taka, the headline price (the seeder's price_bdt_month, which is in poisha). Longer
   * periods are worked out from it (utils/billing-periods). */
  bdtMonth: number
  /** Card price in US dollars (Paddle), shown smaller (the seeder's prices, in cents). */
  usdMonth: number
  usdYear: number
  /** Shown as "Most popular". */
  featured?: boolean
  /** Feature keys (api/app/Support/PlanFeatures.php), from the price list; empty in the built-in list. */
  features?: string[]
  /** Gateway instances the container runs on. */
  replicas?: number
  /** False when the plan has no USD price (it is sold in taka only). */
  usd?: boolean
}

/** The plan marked "Most popular" when it is on sale. */
export const FEATURED_CODE = 'plus'

/** The landing page's plan cards, a short list; /pricing shows every plan. */
export const LANDING_CODES = ['free', 'pro', 'plus', 'business']

/** A plan as GET /api/v1/plans gives it (api/app/Http/Resources/PlanResource.php). */
export interface ApiPlan {
  code: string
  name: string
  request_limit: number
  domain_limit: number
  container_limit?: number | null
  log_retention_days: number | null
  replicas: number
  features?: string[]
  prices: Record<'month' | 'year', { amount_cents: number } | null>
  bdt: Partial<Record<BillingPeriod, number | null>>
}

const dollars = (price: { amount_cents: number } | null | undefined) => (price ? price.amount_cents / 100 : null)

/** A plan from the price list, in the shape the cards use. */
export function planFromApi(p: ApiPlan): PlanInfo {
  const month = dollars(p.prices?.month)
  const year = dollars(p.prices?.year)
  return {
    code: p.code,
    name: p.name,
    requests: p.request_limit,
    domains: p.domain_limit,
    containers: p.container_limit ?? null,
    logsDays: p.log_retention_days || null,
    bdtMonth: p.bdt?.month ?? 0,
    usdMonth: month ?? 0,
    usdYear: year ?? 0,
    featured: p.code === FEATURED_CODE,
    features: p.features ?? [],
    replicas: p.replicas,
    usd: p.code === 'free' || month !== null || year !== null,
  }
}

/** The price list's prices by plan code, with each plan's name and requests (for plans the built-in list lacks). */
export function catalogFromApi(list: ApiPlan[]): CatalogPrices {
  return Object.fromEntries(list.map(p => [p.code, {
    bdt: p.bdt,
    usd: { month: dollars(p.prices?.month), year: dollars(p.prices?.year) },
    name: p.name,
    requests: p.request_limit,
  }]))
}

// Limits and prices mirror api/database/seeders/CatalogSeeder.php (tests/unit/plans-price.test.ts checks them).
export const PLANS: PlanInfo[] = [
  { code: 'free', name: 'Free', requests: 15_000, domains: 1, containers: 1, logsDays: null, bdtMonth: 0, usdMonth: 0, usdYear: 0 },
  { code: 'pro', name: 'Pro', requests: 500_000, domains: 1, containers: 2, logsDays: 3, bdtMonth: 899, usdMonth: 9, usdYear: 90 },
  { code: 'plus', name: 'Plus', requests: 1_500_000, domains: 3, containers: 3, logsDays: 7, bdtMonth: 1_499, usdMonth: 19, usdYear: 190, featured: true },
  { code: 'business', name: 'Business', requests: 5_000_000, domains: 5, containers: 5, logsDays: 30, bdtMonth: 4_499, usdMonth: 49, usdYear: 490 },
]

/** Not a plan you can buy: a card with a starting price and a contact link. */
export const ENTERPRISE = { fromBdt: 13_999, requests: 20_000_000 }

export type Currency = 'BDT' | 'USD'
export type { BillingPeriod }

/**
 * Prices per plan code from GET /api/v1/plans, in whole taka and whole dollars. Null or missing where the API has
 * none, so the list price stays.
 */
export type CatalogPrices = Record<string, {
  bdt: Partial<Record<BillingPeriod, number | null>>
  usd: { month: number | null, year: number | null }
  name?: string
  requests?: number
}>

export interface ShownPrice {
  /** The headline: the monthly price, or the period's price divided by its months. */
  perMonth: string
  /** The period's total under the headline; null by the month and for Free. */
  billed: string | null
  /** How many months the period is (1, 3, 6, 12). */
  months: number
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
export function shownPrice(p: PlanInfo, currency: Currency, period: BillingPeriod, catalog?: CatalogPrices, periods: PeriodInfo[] = DEFAULT_PERIODS): ShownPrice {
  const months = monthsOf(period)
  const live = catalog?.[p.code]
  const amount = currency === 'BDT'
    ? live?.bdt?.[period] ?? takaFor(live?.bdt?.month ?? p.bdtMonth, periods.find(x => x.interval === period) ?? { interval: period, months, discount: 0 })
    : live?.usd?.[period as 'month' | 'year'] ?? (period === 'year' ? p.usdYear : p.usdMonth)
  if (!amount) return { perMonth: money(currency, 0), billed: null, months, per1k: null }

  // Per 1k is worked out from the headline as shown (whole taka, or dollars to the cent) so the two agree.
  const perMonth = amount / months
  const shown = currency === 'BDT' ? Math.round(perMonth) : Math.round(perMonth * 100) / 100
  const per1k = shown / (p.requests / 1000)

  return {
    perMonth: money(currency, perMonth),
    billed: months > 1 ? money(currency, amount) : null,
    months,
    per1k: currency === 'BDT' ? `৳${per1k.toFixed(2)}` : `$${per1k.toFixed(3)}`,
  }
}

/** 10000 → "10k", 500000 → "500k", 5000000 → "5M". Latin digits in every language. */
export function shortCount(n: number): string {
  if (n >= 1_000_000) return `${n / 1_000_000}M`
  if (n >= 1_000) return `${n / 1_000}k`
  return String(n)
}
