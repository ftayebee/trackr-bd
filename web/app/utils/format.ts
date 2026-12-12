export function timeAgo(iso: string | null | undefined): string {
  if (!iso) return '—'
  const s = Math.round((Date.now() - new Date(iso).getTime()) / 1000)
  if (s < 0) return `in ${fmtDuration(-s)}`
  if (s < 10) return 'just now'
  return `${fmtDuration(s)} ago`
}

function fmtDuration(s: number) {
  if (s < 60) return `${s}s`
  if (s < 3600) return `${Math.round(s / 60)}m`
  if (s < 86400) return `${Math.round(s / 3600)}h`
  return `${Math.round(s / 86400)}d`
}

export function fmtNumber(n: number): string {
  return n >= 1_000_000 ? `${n / 1_000_000}M` : n >= 1000 ? `${n / 1000}k` : String(n)
}

export function fmtDate(iso: string | null | undefined): string {
  return iso ? new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : '—'
}

/** USD cents as "$20" or "$20.50". */
export function fmtMoney(cents: number | null | undefined, currency = 'USD'): string {
  if (cents === null || cents === undefined) return '—'
  return new Intl.NumberFormat('en-US', { style: 'currency', currency, minimumFractionDigits: cents % 100 ? 2 : 0 }).format(cents / 100)
}

/** Minor units in any currency: BDT as "৳2,500", USD as "$25". */
export function fmtMinor(minor: number | null | undefined, currency: string): string {
  if (minor === null || minor === undefined) return '—'
  if (currency === 'BDT') return `৳${new Intl.NumberFormat('en-IN', { minimumFractionDigits: minor % 100 ? 2 : 0, maximumFractionDigits: 2 }).format(minor / 100)}`
  return fmtMoney(minor, currency)
}
