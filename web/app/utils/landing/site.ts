export type SiteResult =
  | { ok: true; site: string }
  | { ok: false; reason: 'empty' | 'email' | 'invalid' }

const invalid: SiteResult = { ok: false, reason: 'invalid' }

/** Reduces whatever a visitor typed into a bare, lower-cased (punycode) hostname. */
export function normalizeSite(input: string): SiteResult {
  const raw = input.trim()
  if (!raw) return { ok: false, reason: 'empty' }
  if (raw.includes('@')) return { ok: false, reason: 'email' }

  let host: string
  try {
    host = new URL(/^[a-z][a-z0-9+.-]*:\/\//i.test(raw) ? raw : `http://${raw}`).hostname
  } catch {
    return invalid
  }

  host = host.toLowerCase().replace(/^www\./, '').replace(/\.$/, '')
  if (!host.includes('.')) return invalid
  if (/^\d{1,3}(\.\d{1,3}){3}$/.test(host)) return invalid
  if (!/^[a-z0-9.-]+$/.test(host) || host.includes('..')) return invalid
  return { ok: true, site: host }
}
