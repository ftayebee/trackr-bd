export type PlanCode = 'free' | 'pro' | 'business'

export interface PlanInfo {
  code: PlanCode
  name: string
  blurb: string
  requests: number
  domains: number
  logsDays: number | null
  featured?: boolean
}

// Limits mirror api/database/seeders/CatalogSeeder.php. Prices are not decided, so none are listed.
export const PLANS: PlanInfo[] = [
  { code: 'free', name: 'Free', blurb: 'One site, getting started.', requests: 10_000, domains: 1, logsDays: null },
  { code: 'pro', name: 'Pro', blurb: 'Production traffic and debugging.', requests: 500_000, domains: 2, logsDays: 3, featured: true },
  { code: 'business', name: 'Business', blurb: 'Many sites, one workspace.', requests: 5_000_000, domains: 20, logsDays: 10 },
]
