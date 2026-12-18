import { PLANS, shownPrice, type CatalogPrices } from '~/data/landing/plans'
import { fitPeriod, periodsFor, perPeriod, type BillingPeriod, type PeriodInfo } from '~/utils/billing-periods'

/**
 * The paid plan a visitor picked on the pricing table, carried through sign-up so the first container
 * goes straight into checkout for it. The API keeps it on the account (user.intended_plan), so it
 * survives the verification link being opened on another device.
 */
export type PlanIntent = { plan: string, interval: BillingPeriod, currency: 'BDT' | 'USD' }

const INTERVALS: readonly BillingPeriod[] = ['month', 'quarter', 'half', 'year']
const CURRENCIES = ['BDT', 'USD'] as const
const PLAN_CODE = /^[a-z0-9_-]{1,32}$/

/** The pricing table's button target: Free signs up plainly, a paid plan carries the visitor's choice. */
export function signupLink(code: string, interval: PlanIntent['interval'], currency: PlanIntent['currency']): string {
  if (code === 'free') return '/register'
  return `/register?${new URLSearchParams({ plan: code, interval, currency })}`
}

/** A paid plan from the address bar, or null for Free, junk or anything malformed. */
export function intentFromQuery(q: Record<string, unknown>): PlanIntent | null {
  const { plan, interval = 'month', currency = 'BDT' } = q
  if (typeof plan !== 'string' || !PLAN_CODE.test(plan) || plan === 'free') return null
  if (!INTERVALS.includes(interval as PlanIntent['interval']) || !CURRENCIES.includes(currency as PlanIntent['currency'])) return null
  return { plan, interval: interval as PlanIntent['interval'], currency: currency as PlanIntent['currency'] }
}

/** Where a new account goes: an explicit redirect (an invitation) first, then container creation when there's a plan to pay for or a site to prefill. */
export function afterSignupPath(opts: { redirect?: string, site?: string, intent: PlanIntent | null }): string {
  if (opts.redirect) return opts.redirect
  if (opts.site) return `/app/containers/new?site=${opts.site}`
  return opts.intent ? '/app/containers/new' : '/app'
}

/** A plan sign-up's first container, made for them so they can pay straight away: named after their site. */
export function firstContainerName(site: string): string {
  return site || 'My container'
}

/** Where a plan sign-up pays: their first container, with the picker open on the chosen plan. */
export function payFirstPath(containerId: string, intent: PlanIntent): { path: string, query: Record<string, string> } {
  return { path: `/app/containers/${containerId}`, query: upgradeQuery(intent) }
}

/** The query that opens a container's plan picker, pre-set to a chosen plan when there is one. */
export function upgradeQuery(intent: PlanIntent | null): Record<string, string> {
  return intent ? { upgrade: intent.plan, interval: intent.interval, currency: intent.currency } : { upgrade: '1' }
}

/** The payment method to pre-select: the first in the chosen currency, else the first on offer. */
export function methodForCurrency(gateways: { key: string, currency: string }[], currency: string): string | null {
  return (gateways.find(g => g.currency === currency) ?? gateways[0])?.key ?? null
}

/** "Pro · ৳999/month", "Pro · ৳2,847/3 months" or "Pro · ৳9,950/year", live prices first; null for a plan we don't list. */
export function intentSummary(intent: PlanIntent, catalog?: CatalogPrices, periods?: PeriodInfo[]): string | null {
  const live = catalog?.[intent.plan]
  // A plan the admin added is not in the built-in list: build it from the price list.
  const p = PLANS.find(x => x.code === intent.plan)
    ?? (live?.name && live.requests ? { code: intent.plan, name: live.name, requests: live.requests, domains: 0, logsDays: null, bdtMonth: live.bdt.month ?? 0, usdMonth: live.usd.month ?? 0, usdYear: live.usd.year ?? 0 } : null)
  if (!p) return null
  const shown = shownPrice(p, intent.currency, intent.interval, catalog, periods)
  return `${p.name} · ${shown.billed ?? shown.perMonth}/${perPeriod(intent.interval)}`
}

/**
 * The choice as it can be bought now, as the API stores it at sign-up (CreateNewUser): USD becomes taka while USD
 * is off, and a period no longer offered in that currency becomes monthly.
 */
export function offeredIntent(intent: PlanIntent, billing?: { usd: boolean, periods: PeriodInfo[] }): PlanIntent {
  const currency = billing?.usd === false ? 'BDT' : intent.currency
  return { ...intent, currency, interval: fitPeriod(intent.interval, periodsFor(currency, billing?.periods)) }
}
