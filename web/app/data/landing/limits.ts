import type { Translate } from '~/data/landing/translate'

export const LIMIT_POLICY = {
  warnAt: [80, 100],
  blockAt: 110,
  paidGraceDays: 3,
  deletesData: false,
  billsOverage: false,
  status: 'at launch',
} as const

/** The one limit-policy sentence, in the current language, built from LIMIT_POLICY's numbers. */
export function limitPolicySentence(t: Translate): string {
  const [first, second] = LIMIT_POLICY.warnAt
  return t('limits.policy', { first, second, block: LIMIT_POLICY.blockAt, days: LIMIT_POLICY.paidGraceDays })
}

export type Competitor = 'Stape' | 'TAGGRS' | 'PixelFly' | 'Addingwell'

// What each competitor does over its limit. The wording is per language (limits.competitors.<name>); the numbers
// it quotes and the source are facts, kept here.
export const COMPETITOR_LIMITS: { name: Competitor, params?: Record<string, number>, source: string }[] = [
  { name: 'Stape', params: { pct: 110 }, source: 'https://stape.io/helpdesk/documentation/request-limits-and-pause-logic' },
  { name: 'TAGGRS', source: 'https://taggrs.io/prices' },
  { name: 'PixelFly', source: 'https://pixelfly.io/pricing' },
  { name: 'Addingwell', source: 'https://www.addingwell.com/pricing' },
]

/** A competitor's over-limit behaviour as one sentence, with its full stop. */
export function competitorBehaviour(t: Translate, name: Competitor): string {
  const entry = COMPETITOR_LIMITS.find(c => c.name === name)
  if (!entry) throw new Error(`No limit behaviour for ${name}`)
  return t('common.sentence', { text: t(`limits.competitors.${name}`, entry.params) })
}
