import type { PlanInfo } from '~/data/landing/plans'

/**
 * Stape's sGTM hosting plans as https://stape.io/price shows them. These are sourced facts: check the page and update
 * `checkedOn` when they change. Monthly prices are the "billed monthly" figures; `usdYearly` is the per-month price
 * when billed annually (Stape says 20% off).
 */
export const STAPE = {
  checkedOn: '2026-12-18',
  source: 'https://stape.io/price',
  yearlyDiscount: 20,
  plans: [
    { name: 'Free', requests: 10_000, usdMonth: 0, usdYearly: 0, logsDays: null, domains: null },
    { name: 'Pro', requests: 500_000, usdMonth: 20, usdYearly: 17, logsDays: 3, domains: null },
    { name: 'Business', requests: 5_000_000, usdMonth: 100, usdYearly: 83, logsDays: 10, domains: 20 },
    { name: 'Enterprise', requests: 20_000_000, usdMonth: 200, usdYearly: 167, logsDays: null, domains: 50 },
  ],
} as const

export type StapePlan = (typeof STAPE.plans)[number]

/** Used until GET /api/v1/platform gives the day's rate (billing.bdt_per_usd). */
export const FALLBACK_BDT_PER_USD = 124

/** Monthly request volumes the side-by-side prices are worked out for. */
export const VOLUMES = [10_000, 100_000, 500_000, 1_000_000, 2_000_000, 5_000_000, 10_000_000, 20_000_000, 50_000_000]

export interface VolumeRow {
  requests: number
  trackr: PlanInfo | null
  stape: StapePlan | null
  /** Taka a month for each; null where the side has no plan that covers it (a custom quote). */
  trackrBdt: number | null
  stapeBdt: number | null
  stapeUsd: number | null
  /** Whole percent saved on Trackr; null when either side is free or quoted. */
  savePct: number | null
}

/**
 * For each volume, the cheapest plan on each side that covers it, at monthly billing, with Stape's dollars in taka
 * at `bdtPerUsd`. Trackr's plans come cheapest first (the price list's order).
 */
export function volumeRows(plans: PlanInfo[], bdtPerUsd: number, volumes = VOLUMES): VolumeRow[] {
  const top = Math.max(...plans.map(p => p.requests), ...STAPE.plans.map(p => p.requests))
  return volumes.filter(v => v <= top).map((requests) => {
    const trackr = [...plans].sort((a, b) => a.requests - b.requests).find(p => p.requests >= requests) ?? null
    const stape = STAPE.plans.find(p => p.requests >= requests) ?? null
    const trackrBdt = trackr ? trackr.bdtMonth : null
    const stapeUsd = stape ? stape.usdMonth : null
    const stapeBdt = stapeUsd === null ? null : Math.round(stapeUsd * bdtPerUsd)
    const savePct = trackrBdt && stapeBdt ? Math.round((1 - trackrBdt / stapeBdt) * 100) : null
    return { requests, trackr, stape, trackrBdt, stapeBdt, stapeUsd, savePct }
  })
}
