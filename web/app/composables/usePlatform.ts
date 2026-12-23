import type { PeriodInfo } from '~/utils/billing-periods'

export interface PlatformInfo {
  maintenance: { enabled: boolean, message: string }
  signup_open: boolean
  company: { name: string, support_email: string, whatsapp: string | null }
  /** Display rate for taka prices beside USD. */
  bdt_per_usd: number
  /** Whether USD is offered, and the taka billing periods on offer with their discounts. */
  billing?: { usd: boolean, periods: PeriodInfo[] }
  /** trackr.bd's own marketing tags (Settings → Tracking tags); null = not loaded. */
  tracking?: TrackingIds
}

export interface TrackingIds {
  gtm_id: string | null
  /** Where gtm.js loads from instead of Google, e.g. https://data.trackr.bd. */
  gtm_server_url: string | null
  meta_pixel_id: string | null
  google_ads_id: string | null
}

/** Public platform facts (maintenance banner, sign-up open), fetched once per page load. */
export function usePlatform() {
  const info = useState<PlatformInfo | null>('platform', () => null)
  async function load(force = false) {
    if (info.value && !force) return info.value
    try {
      info.value = await api<PlatformInfo>('/api/v1/platform')
    } catch {
      // The banner is optional; a failed fetch just shows nothing.
    }
    return info.value
  }
  return { info, load }
}
