import { describe, expect, it } from 'vitest'
import { catalogFromApi, planFromApi, type ApiPlan } from '~/data/landing/plans'
import { featureKeys, firstPlanWith } from '~/data/pricing/features'
import { STAPE, volumeRows } from '~/data/pricing/stape'
import { intentSummary } from '~/utils/plan-intent'
import { estimateMonthlyRequests, recommendPlan } from '~/utils/landing/estimate'

const api = (code: string, name: string, requests: number, bdt: number, usdCents: number | null, features: string[] = []): ApiPlan => ({
  code, name, request_limit: requests, domain_limit: 1, log_retention_days: code === 'free' ? 0 : 3, replicas: 1, features,
  prices: { month: usdCents === null ? null : { amount_cents: usdCents }, year: usdCents === null ? null : { amount_cents: usdCents * 10 } },
  bdt: { month: bdt, quarter: bdt * 3, half: bdt * 6, year: bdt * 12 },
})

const LIST = [
  api('free', 'Free', 15_000, 0, 0, ['custom_loader']),
  api('starter', 'Starter', 100_000, 399, null, ['logs']),
  api('pro', 'Pro', 500_000, 899, 900, ['logs', 'cookie_keeper']),
  api('plusplus', 'Plus+', 2_000_000, 2_499, null, ['logs', 'cookie_keeper', 'fancy_new']),
]
const plans = LIST.map(planFromApi)

describe('plans from the price list', () => {
  it('keeps every plan the admin has on sale, in order', () => {
    expect(plans.map(p => p.code)).toEqual(['free', 'starter', 'pro', 'plusplus'])
    expect(plans[0]).toMatchObject({ logsDays: null, bdtMonth: 0, usd: true })
    expect(plans[1]).toMatchObject({ name: 'Starter', requests: 100_000, bdtMonth: 399, usd: false })
    expect(plans[2]).toMatchObject({ usdMonth: 9, usdYear: 90, usd: true })
  })

  it('names an admin-added plan in the sign-up summary', () => {
    expect(intentSummary({ plan: 'starter', interval: 'month', currency: 'BDT' }, catalogFromApi(LIST))).toBe('Starter · ৳399/month')
    expect(intentSummary({ plan: 'starter', interval: 'month', currency: 'BDT' })).toBeNull()
  })

  it('recommends from every plan on sale', () => {
    expect(recommendPlan(estimateMonthlyRequests(10_000), plans)).toBe('starter')
    expect(recommendPlan(1_500_000, plans)).toBe('plusplus')
    expect(recommendPlan(3_000_000, plans)).toBe('contact')
  })

  it('lists known features first, then new ones, and finds the first plan with each', () => {
    expect(featureKeys(plans).at(-1)).toBe('fancy_new')
    expect(firstPlanWith(plans, 'cookie_keeper')?.code).toBe('pro')
    expect(firstPlanWith(plans, 'alerts_slack')).toBeNull()
  })
})

describe('Trackr vs Stape at the same traffic', () => {
  const rows = volumeRows(plans, 125)

  it('picks the cheapest plan on each side that covers the volume', () => {
    const at = (n: number) => rows.find(r => r.requests === n)!
    expect(at(10_000)).toMatchObject({ trackrBdt: 0, stapeUsd: 0, savePct: null })
    expect(at(100_000).trackr?.code).toBe('starter')
    expect(at(100_000).stape?.name).toBe('Pro')
    // ৳399 against $20 × 125 = ৳2,500
    expect(at(100_000)).toMatchObject({ stapeBdt: 2_500, savePct: 84 })
    expect(at(1_000_000).stape?.name).toBe('Business')
  })

  it('says custom quote where a side has no plan that covers it', () => {
    const fiveM = rows.find(r => r.requests === 5_000_000)!
    expect(fiveM.trackr).toBeNull()
    expect(fiveM.stape?.name).toBe('Business')
    expect(rows.at(-1)!.requests).toBe(STAPE.plans.at(-1)!.requests)
  })
})
