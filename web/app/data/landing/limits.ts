export const LIMIT_POLICY = {
  warnAt: [80, 100],
  blockAt: 110,
  paidGraceDays: 3,
  deletesData: false,
  billsOverage: false,
  status: 'at launch',
} as const

export function limitPolicySentence(): string {
  const [first, second] = LIMIT_POLICY.warnAt
  const days = LIMIT_POLICY.paidGraceDays
  return `Warnings at ${first}% and ${second}% of your monthly requests. `
    + `At ${LIMIT_POLICY.blockAt}%, Free is soft-blocked and paid plans get ${days} days' grace first. `
    + `Nothing is deleted, tracking resumes when you upgrade or the month resets, and you're never billed for overage.`
}

export const COMPETITOR_LIMITS: { name: string, behaviour: string, source: string }[] = [
  { name: 'Stape', behaviour: 'Pro pauses at 110% of the limit, with no grace period', source: 'https://stape.io/helpdesk/documentation/request-limits-and-pause-logic' },
  { name: 'TAGGRS', behaviour: 'Data stops being forwarded unless auto-upgrade is on', source: 'https://taggrs.io/prices' },
  { name: 'PixelFly', behaviour: 'Tracking pauses until the monthly reset', source: 'https://pixelfly.io/pricing' },
  { name: 'Addingwell', behaviour: 'Overage is billed automatically', source: 'https://www.addingwell.com/pricing' },
]
