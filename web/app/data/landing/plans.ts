export type PlanCode = 'free' | 'pro' | 'business'

export interface PlanInfo {
  code: PlanCode
  /** Product name, the same in every language. The blurb is per language: plans.blurbs.<code>. */
  name: string
  requests: number
  domains: number
  logsDays: number | null
  featured?: boolean
}

// Limits mirror api/database/seeders/CatalogSeeder.php. Prices are not decided, so none are listed.
export const PLANS: PlanInfo[] = [
  { code: 'free', name: 'Free', requests: 10_000, domains: 1, logsDays: null },
  { code: 'pro', name: 'Pro', requests: 500_000, domains: 2, logsDays: 3, featured: true },
  { code: 'business', name: 'Business', requests: 5_000_000, domains: 20, logsDays: 10 },
]

/** 10000 → "10k", 500000 → "500k", 5000000 → "5M". Latin digits in every language. */
export function shortCount(n: number): string {
  if (n >= 1_000_000) return `${n / 1_000_000}M`
  if (n >= 1_000) return `${n / 1_000}k`
  return String(n)
}
