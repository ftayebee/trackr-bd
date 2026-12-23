import type { TrackingIds } from '~/composables/usePlatform'
import { isGtmWebId } from '~/utils/gtm-snippet'

/** trackr.bd's own marketing tags (GTM, Meta Pixel, Google Ads), set in Admin → Settings → Tracking tags. */

export type SiteTag = 'gtm' | 'google_ads' | 'meta_pixel'

const PIXEL_ID = /^[0-9]{8,20}$/
const ADS_ID = /^AW-[0-9]{6,15}$/
const GOOGLE = 'https://www.googletagmanager.com'

/** The admin panel never loads marketing tags. */
export function isAdminPath(path: string): boolean {
  return path === '/admin' || path.startsWith('/admin/')
}

/** Where gtm.js loads from: the given https server container, else Google. Anything else falls back to Google. */
export function gtmBase(serverUrl: string | null): string {
  if (!serverUrl) return GOOGLE
  try {
    const url = new URL(serverUrl)
    if (url.protocol !== 'https:' || url.search || url.hash || url.username) return GOOGLE
    return `${url.origin}${url.pathname}`.replace(/\/+$/, '')
  } catch {
    return GOOGLE
  }
}

/** The tags whose IDs are set and well-formed. The API validates them too; this keeps a bad value out of a script URL. */
export function activeTags(ids: TrackingIds): SiteTag[] {
  const tags: SiteTag[] = []
  if (ids.gtm_id && isGtmWebId(ids.gtm_id)) tags.push('gtm')
  if (ids.google_ads_id && ADS_ID.test(ids.google_ads_id)) tags.push('google_ads')
  if (ids.meta_pixel_id && PIXEL_ID.test(ids.meta_pixel_id)) tags.push('meta_pixel')
  return tags
}

/**
 * Add each set tag's script, as its vendor's standard snippet does, and record the first page view.
 * Returns the tags installed.
 */
export function installSiteTags(ids: TrackingIds, w: any = window, d: Document = document): SiteTag[] {
  const tags = activeTags(ids)
  if (!tags.length) return tags
  const addScript = (src: string) => {
    const s = d.createElement('script')
    s.async = true
    s.src = src
    d.head.appendChild(s)
  }

  w.dataLayer = w.dataLayer || []
  if (tags.includes('gtm')) {
    w.dataLayer.push({ 'gtm.start': Date.now(), 'event': 'gtm.js' })
    addScript(`${gtmBase(ids.gtm_server_url)}/gtm.js?id=${ids.gtm_id}`)
  }
  if (tags.includes('google_ads')) {
    w.gtag = w.gtag || function () { w.dataLayer.push(arguments) }
    w.gtag('js', new Date())
    w.gtag('config', ids.google_ads_id)
    addScript(`${GOOGLE}/gtag/js?id=${ids.google_ads_id}`)
  }
  if (tags.includes('meta_pixel')) {
    if (!w.fbq) {
      const fbq: any = function () {
        fbq.callMethod ? fbq.callMethod.apply(fbq, arguments) : fbq.queue.push(arguments)
      }
      Object.assign(fbq, { push: fbq, loaded: true, version: '2.0', queue: [] })
      w.fbq = fbq
      w._fbq = w._fbq || fbq
      addScript('https://connect.facebook.net/en_US/fbevents.js')
    }
    w.fbq('init', ids.meta_pixel_id)
    w.fbq('track', 'PageView')
  }
  return tags
}

/**
 * A page view after a client-side navigation. GTM is left out: its History Change trigger sees these itself.
 */
export function trackPageView(ids: TrackingIds, tags: SiteTag[], w: any = window): void {
  if (tags.includes('google_ads') && w.gtag) {
    w.gtag('event', 'page_view', { send_to: ids.google_ads_id, page_location: w.location.href, page_title: w.document?.title })
  }
  if (tags.includes('meta_pixel') && w.fbq) w.fbq('track', 'PageView')
}
