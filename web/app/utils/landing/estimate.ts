import { PLANS } from '~/data/landing/plans'
import type { PlanCode } from '~/data/landing/plans'

export const VISITORS_MIN = 1_000
export const VISITORS_MAX = 2_000_000
/** Assumptions behind the estimate, shown next to it on the page. */
export const PAGES_PER_VISIT = 3
export const REQUESTS_PER_PAGE = 2

export function estimateMonthlyRequests(visitors: number, pagesPerVisit = PAGES_PER_VISIT, requestsPerPage = REQUESTS_PER_PAGE): number {
  return Math.round(visitors * pagesPerVisit * requestsPerPage)
}

export function recommendPlan(requests: number, plans = PLANS): PlanCode | 'contact' {
  return plans.find(p => p.requests >= requests)?.code ?? 'contact'
}

/** Maps a slider position (0..steps) to visitors on a log scale, rounded to 2 significant figures. */
export function sliderToVisitors(pos: number, steps: number): number {
  const t = Math.min(Math.max(pos / steps, 0), 1)
  if (t === 0) return VISITORS_MIN
  if (t === 1) return VISITORS_MAX
  const raw = VISITORS_MIN * (VISITORS_MAX / VISITORS_MIN) ** t
  return Number(raw.toPrecision(2))
}
