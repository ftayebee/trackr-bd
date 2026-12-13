import { fmtMinor } from '~/utils/format'

/**
 * A plan's price in the plan picker. A dollar price gets the taka estimate beside it (spec: BDT beside USD), from
 * the plan's `bdt` (the admin-set taka price, else dollars times the display rate); a taka price stands alone.
 */
export function planPriceLabel(p: { code: string, amount: number | null, currency: 'USD' | 'BDT', interval: 'month' | 'year', bdt: number | null }): string {
  if (p.code === 'free') return 'Free'
  if (p.amount === null) return '—'
  const label = `${fmtMinor(p.amount, p.currency)} / ${p.interval}`
  if (p.currency !== 'USD' || !p.bdt) return label

  return `${label} · ≈ ৳${new Intl.NumberFormat('en-IN').format(p.bdt)}`
}
