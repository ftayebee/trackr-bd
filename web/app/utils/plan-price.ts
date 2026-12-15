import { fmtMinor } from '~/utils/format'
import { perPeriod, type BillingPeriod } from '~/utils/billing-periods'

/**
 * A plan's price in the plan picker. A dollar price gets the taka beside it: the plan's set taka price (`bdtExact`),
 * else an estimate at the display rate, marked ≈. A taka price stands alone.
 */
export function planPriceLabel(p: { code: string, amount: number | null, currency: 'USD' | 'BDT', interval: BillingPeriod, bdt: number | null, bdtExact?: boolean }): string {
  if (p.code === 'free') return 'Free'
  if (p.amount === null) return '—'
  const label = `${fmtMinor(p.amount, p.currency)} / ${perPeriod(p.interval)}`
  if (p.currency !== 'USD' || !p.bdt) return label

  return `${label} · ${p.bdtExact ? '' : '≈ '}৳${new Intl.NumberFormat('en-IN').format(p.bdt)}`
}
