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

/** Taka per 1,000 requests at the monthly price, to 2 decimals ("3.33"); null for Free. */
export function bdtPer1k(p: Pick<PlanInfo, 'bdtMonth' | 'requests'>): string | null {
  return p.bdtMonth ? (p.bdtMonth / (p.requests / 1000)).toFixed(2) : null
}

/** Taka per plan code from GET /api/v1/plans (`bdt`): an admin-set taka price, else dollars times the rate. */
export type CatalogBdt = Record<string, { month: number | null, year: number | null }>

/**
 * The homepage's monthly taka for a plan: the API's figure once the price list loads (so an admin's change shows
 * and matches the plan picker and taka checkout), else the list price the page was built with.
 */
export function homepageBdt(plan: Pick<PlanInfo, 'code' | 'bdtMonth'>, catalog?: CatalogBdt): number {
  return catalog?.[plan.code]?.month ?? plan.bdtMonth
}

/** 10000 → "10k", 500000 → "500k", 5000000 → "5M". Latin digits in every language. */
export function shortCount(n: number): string {
  if (n >= 1_000_000) return `${n / 1_000_000}M`
  if (n >= 1_000) return `${n / 1_000}k`
  return String(n)
}
