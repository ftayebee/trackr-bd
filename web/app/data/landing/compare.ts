import { COMPETITOR_LIMITS, competitorBehaviour, limitPolicySentence, type Competitor } from '~/data/landing/limits'
import { PLANS, shortCount, type PlanInfo } from '~/data/landing/plans'
import type { Translate } from '~/data/landing/translate'

function source(name: Competitor): string {
  const entry = COMPETITOR_LIMITS.find(c => c.name === name)
  if (!entry) throw new Error(`No source for ${name}`)
  return entry.source
}

/**
 * A table cell. Prices, tiers and counts are sourced facts and stay as written here in every language;
 * only the wording around them (compare.cells.<key>) is translated.
 */
export type CompareCell =
  | { key: string, params?: Record<string, string> }
  | { policy: true }
  | { competitor: Competitor }

const cell = (key: string, params?: Record<string, string>): CompareCell => ({ key, params })

export interface CompareTable {
  checkedOn: string
  columns: string[]
  rows: { id: string, cells: [CompareCell, CompareCell, CompareCell, CompareCell] }[]
  sources: { id: string, key: 'pricing' | 'requestLimits', name: Competitor, url: string }[]
}

/**
 * The table, with Trackr's column taken from the given plans (the price list once it loads, so an admin's change
 * shows): the Free plan's requests and the smallest plan that covers about 500k a month. The other columns are the
 * competitors' published figures.
 */
export function compareTable(plans: PlanInfo[] = PLANS): CompareTable {
  const free = plans.find(p => p.code === 'free') ?? PLANS[0]!
  const for500k = plans.filter(p => p.requests >= 500_000 && p.bdtMonth > 0).sort((a, b) => a.requests - b.requests || a.bdtMonth - b.bdtMonth)[0]
    ?? PLANS.find(p => p.requests >= 500_000)!
  return {
    checkedOn: '2026-12-12',
    columns: ['Trackr', 'Stape', 'TAGGRS', 'PixelFly'],
    rows: [
      { id: 'realSgtm', cells: [cell('yesGoogleImage'), cell('yes'), cell('yes'), cell('yes')] },
      {
        id: 'freeTier',
        cells: [cell('requestsPerMonth', { n: shortCount(free.requests) }), cell('requestsPerMonth', { n: '10k' }), cell('requestsPerMonth', { n: '10k' }), cell('eventsPerMonth', { n: '15k' })],
      },
      {
        id: 'around500k',
        cells: [
          cell('planPrice', { plan: for500k.name, price: `৳${for500k.bdtMonth.toLocaleString('en-US')}` }),
          cell('billedYearly', { price: '$17' }),
          cell('tierBilledYearly', { tier: '750k', price: '€22' }),
          cell('approxUsd', { price: '৳1,200', usd: '$10' }),
        ],
      },
      { id: 'overLimit', cells: [{ policy: true }, { competitor: 'Stape' }, { competitor: 'TAGGRS' }, { competitor: 'PixelFly' }] },
      { id: 'dnsDiagnostics', cells: [cell('yes'), cell('notShownPublicly'), cell('notShownPublicly'), cell('notShownPublicly')] },
    ],
    sources: [
      { id: 'stape-pricing', key: 'pricing', name: 'Stape', url: 'https://stape.io/price' },
      { id: 'stape-limits', key: 'requestLimits', name: 'Stape', url: source('Stape') },
      { id: 'taggrs-pricing', key: 'pricing', name: 'TAGGRS', url: source('TAGGRS') },
      { id: 'pixelfly-pricing', key: 'pricing', name: 'PixelFly', url: source('PixelFly') },
    ],
  }
}

/** The table with the built-in plans (the built page's first render). */
export const COMPARE: CompareTable = compareTable()

export function compareCellText(t: Translate, c: CompareCell): string {
  if ('policy' in c) return limitPolicySentence(t)
  if ('competitor' in c) return competitorBehaviour(t, c.competitor)
  return t(`compare.cells.${c.key}`, c.params)
}
