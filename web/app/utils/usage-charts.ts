const DAY_MS = 86_400_000
const MAX_BAR = 24
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

/** Requests by the end of the window at the pace so far. Null before one full day has passed: too little to go on. */
export function projectMonthEnd(requests: number, windowStart: Date, windowEnd: Date, now: Date): number | null {
  const total = windowEnd.getTime() - windowStart.getTime()
  const elapsed = Math.min(now.getTime() - windowStart.getTime(), total)
  if (!(total > 0) || !(elapsed >= DAY_MS)) return null
  return Math.round(requests * total / elapsed)
}

/** The top of a chart's scale: 1, 2 or 5 × a power of ten, at or above max (1 when there is nothing to show). */
export function niceMax(max: number): number {
  if (!Number.isFinite(max) || max <= 0) return 1
  const power = 10 ** Math.floor(Math.log10(max))
  return ([1, 2, 5].find(m => m * power >= max) ?? 10) * power
}

/**
 * One bar per value, on a scale from 0 to niceMax of the values. Bars are at most 24px thick and centred in equal
 * slots; the gap shrinks with the slots, so many bars get thinner but never touch. Any value above 0 is at least 1px high.
 */
export function barGeometry(values: number[], width: number, height: number, gap = 2): { x: number, y: number, w: number, h: number }[] {
  const slot = width / values.length
  const w = Math.min(MAX_BAR, slot - Math.min(gap, slot / 3))
  const scale = niceMax(Math.max(0, ...values))
  return values.map((value, i) => {
    const h = value > 0 ? Math.min(height, Math.max(1, value / scale * height)) : 0
    return { x: i * slot + (slot - w) / 2, y: height - h, w, h }
  })
}

/** A day as "27 Nov", in UTC like the API's dates. */
export function shortDay(iso: string): string {
  const d = new Date(iso)
  return Number.isNaN(d.getTime()) ? '' : `${d.getUTCDate()} ${MONTHS[d.getUTCMonth()]}`
}

/** shortDay, with the year when it is not the current one (UTC): "27 Nov" or "27 Nov 2025". */
export function sinceDay(iso: string, now: Date): string {
  const day = shortDay(iso)
  const year = new Date(iso).getUTCFullYear()
  return day && year !== now.getUTCFullYear() ? `${day} ${year}` : day
}

/** An exact count with grouped digits: 48,731. */
export function fmtCount(n: number): string {
  return n.toLocaleString('en-US')
}
