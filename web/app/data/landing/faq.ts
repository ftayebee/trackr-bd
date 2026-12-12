import { limitPolicySentence } from '~/data/landing/limits'
import { REGIONS, regionLabel } from '~/data/landing/regions'
import { listOr, type Translate } from '~/data/landing/translate'
import { REQUESTS_PER_PAGE } from '~/utils/landing/estimate'

export interface FaqItem { id: FaqId, q: string, a: string }

// The questions, in page order. Their text is per language: faq.items.<id>.q / .a in the locale messages.
export const FAQ_IDS = ['whatIs', 'request', 'limit', 'cloudflare', 'consent', 'migrate', 'region', 'zaraz'] as const
export type FaqId = (typeof FAQ_IDS)[number]

/** Plain text only: the same strings feed the accordion and the FAQPage JSON-LD. */
export function faqItems(t: Translate): FaqItem[] {
  const params = {
    policy: limitPolicySentence(t),
    regions: listOr(t, REGIONS.map(r => regionLabel(t, r))),
    perPage: REQUESTS_PER_PAGE,
  }
  return FAQ_IDS.map(id => ({ id, q: t(`faq.items.${id}.q`), a: t(`faq.items.${id}.a`, params) }))
}
