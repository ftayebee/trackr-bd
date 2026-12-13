/** The gateway keeps each container's newest 1,000 requests (LTRIM), for at most the plan's retention days. */
export const REQUEST_LOG_CAP = 1000

/** What the Requests panel covers: on a busy container 1,000 requests can be minutes, not days. */
export function requestLogScope(retentionDays: number): string {
  return `Last ${REQUEST_LOG_CAP.toLocaleString('en-US')} requests, up to ${retentionDays} ${retentionDays === 1 ? 'day' : 'days'}`
}
