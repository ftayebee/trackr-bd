import type { PlanInfo } from '~/data/landing/plans'

/** Every feature a plan can list, in the order the comparison shows them (api/app/Support/PlanFeatures.php). */
export const FEATURE_KEYS = [
  'custom_loader', 'geo_headers', 'logs', 'cookie_keeper', 'bot_detection',
  'alerts_email', 'alerts_slack', 'alerts_webhook', 'multi_domain',
] as const

/** A feature's label in the current language; an unknown key (added in the API later) reads as words. */
export function featureLabel(t: (k: string) => string, te: (k: string) => boolean, key: string): string {
  const k = `pricing.features.${key}`
  return te(k) ? t(k) : key.replace(/_/g, ' ').replace(/^\w/, c => c.toUpperCase())
}

/** The features shown in the comparison: the known ones, then any others a plan lists. */
export function featureKeys(plans: PlanInfo[]): string[] {
  const extra = [...new Set(plans.flatMap(p => p.features ?? []))].filter(k => !(FEATURE_KEYS as readonly string[]).includes(k))
  return [...FEATURE_KEYS, ...extra]
}

/** The first plan (cheapest first) that lists a feature, or null. */
export function firstPlanWith(plans: PlanInfo[], key: string): PlanInfo | null {
  return plans.find(p => p.features?.includes(key)) ?? null
}
