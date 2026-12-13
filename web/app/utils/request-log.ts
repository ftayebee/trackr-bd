import { PLANS } from '~/data/landing/plans'

/** The gateway keeps each container's newest 1,000 requests (LTRIM), for at most the plan's retention days. */
export const REQUEST_LOG_CAP = 1000

/** What the Requests panel covers: on a busy container 1,000 requests can be minutes, not days. */
export function requestLogScope(retentionDays: number): string {
  return `Last ${REQUEST_LOG_CAP.toLocaleString('en-US')} requests, up to ${retentionDays} ${retentionDays === 1 ? 'day' : 'days'}`
}

/** The paid plans and their log days, for the upgrade hint: "Pro (3 days), Plus (7 days) and Business (30 days)". */
export function requestLogPlans(plans = PLANS): string {
  const parts = plans.filter(p => p.logsDays).map(p => `${p.name} (${p.logsDays} ${p.logsDays === 1 ? 'day' : 'days'})`)
  return parts.length > 1 ? `${parts.slice(0, -1).join(', ')} and ${parts.at(-1)}` : (parts[0] ?? '')
}
