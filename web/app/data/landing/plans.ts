export type PlanCode = 'free' | 'pro' | 'business'

export interface PlanInfo {
  code: PlanCode
  /** Product name, the same in every language. The blurb is per language: plans.blurbs.<code>. */
  name: string
  requests: number
  domains: number
  logsDays: number | null
  /** List price in US dollars, the same as the catalog (api/database/seeders/CatalogSeeder.php). */
  usdMonth: number
  usdYear: number
  featured?: boolean
}

// Limits and prices mirror api/database/seeders/CatalogSeeder.php (tests/unit/plans-price.test.ts checks them).
export const PLANS: PlanInfo[] = [
  { code: 'free', name: 'Free', requests: 10_000, domains: 1, logsDays: null, usdMonth: 0, usdYear: 0 },
  { code: 'pro', name: 'Pro', requests: 500_000, domains: 2, logsDays: 3, usdMonth: 20, usdYear: 200, featured: true },
  { code: 'business', name: 'Business', requests: 5_000_000, domains: 20, logsDays: 10, usdMonth: 100, usdYear: 1000 },
]

/** The display rate the prerendered page uses until /api/v1/platform answers (billing.bdt_per_usd's default). */
export const DEFAULT_BDT_PER_USD = 122

/** A dollar price in whole taka at `rate`, rounded to the nearest ৳10 (as App\Support\BdtPrice does). */
export function bdtFor(usd: number, rate: number): number {
  return Math.round((usd * rate) / 10) * 10
}

/** Taka per plan code from GET /api/v1/plans (`bdt`): an admin-set taka price, else dollars times the rate. */
export type CatalogBdt = Record<string, { month: number | null, year: number | null }>

/**
 * The homepage's monthly taka for a plan: the API's figure (so it matches the plan picker and taka checkout once an
 * admin sets a taka price), else dollars times the rate until the price list loads.
 */
export function homepageBdt(code: string, usdMonth: number, rate: number, catalog?: CatalogBdt): number {
  return catalog?.[code]?.month ?? bdtFor(usdMonth, rate)
}

/** 10000 → "10k", 500000 → "500k", 5000000 → "5M". Latin digits in every language. */
export function shortCount(n: number): string {
  if (n >= 1_000_000) return `${n / 1_000_000}M`
  if (n >= 1_000) return `${n / 1_000}k`
  return String(n)
}
