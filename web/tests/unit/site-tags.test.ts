import { describe, expect, it } from 'vitest'
import { activeTags, gtmBase, installSiteTags, isAdminPath, trackPageView } from '~/utils/site-tags'

const none = { gtm_id: null, gtm_server_url: null, meta_pixel_id: null, google_ads_id: null }
const all = { gtm_id: 'GTM-ABC1234', gtm_server_url: 'https://data.trackr.bd/', meta_pixel_id: '1234567890123456', google_ads_id: 'AW-123456789' }

function fakePage() {
  const scripts: string[] = []
  const d = { createElement: () => ({}), head: { appendChild: (s: { src: string }) => scripts.push(s.src) } } as unknown as Document
  const w: any = { location: { href: 'https://trackr.bd/pricing' }, document: { title: 'Pricing' } }
  return { scripts, d, w }
}

describe('site tags', () => {
  it('keeps the admin panel untracked', () => {
    expect(isAdminPath('/admin')).toBe(true)
    expect(isAdminPath('/admin/settings')).toBe(true)
    expect(isAdminPath('/administrator')).toBe(false)
    expect(isAdminPath('/app')).toBe(false)
  })

  it('loads gtm.js from an https server container, else from Google', () => {
    expect(gtmBase(null)).toBe('https://www.googletagmanager.com')
    expect(gtmBase('https://data.trackr.bd/')).toBe('https://data.trackr.bd')
    expect(gtmBase('http://data.trackr.bd')).toBe('https://www.googletagmanager.com')
    expect(gtmBase('javascript:alert(1)')).toBe('https://www.googletagmanager.com')
  })

  it('ignores IDs that are empty or malformed', () => {
    expect(activeTags(none)).toEqual([])
    expect(activeTags({ ...none, gtm_id: 'GTM-1"<x', meta_pixel_id: 'abc', google_ads_id: 'G-123456' })).toEqual([])
  })

  it('adds nothing when no ID is set', () => {
    const { scripts, d, w } = fakePage()
    expect(installSiteTags(none, w, d)).toEqual([])
    expect(scripts).toEqual([])
    expect(w.dataLayer).toBeUndefined()
  })

  it('installs each set tag and records the first page view', () => {
    const { scripts, d, w } = fakePage()
    expect(installSiteTags(all, w, d)).toEqual(['gtm', 'google_ads', 'meta_pixel'])
    expect(scripts).toEqual([
      'https://data.trackr.bd/gtm.js?id=GTM-ABC1234',
      'https://www.googletagmanager.com/gtag/js?id=AW-123456789',
      'https://connect.facebook.net/en_US/fbevents.js',
    ])
    expect(w.dataLayer[0].event).toBe('gtm.js')
    expect([...w.dataLayer[2]]).toEqual(['config', 'AW-123456789'])
    expect(w.fbq.queue.map((a: IArguments) => [...a])).toEqual([['init', '1234567890123456'], ['track', 'PageView']])
  })

  it('sends Pixel and Ads page views on later navigations, not GTM ones', () => {
    const { d, w } = fakePage()
    const tags = installSiteTags(all, w, d)
    const before = w.dataLayer.length
    trackPageView(all, tags, w)
    expect(w.dataLayer).toHaveLength(before + 1)
    expect([...w.dataLayer.at(-1)]).toEqual(['event', 'page_view', { send_to: 'AW-123456789', page_location: 'https://trackr.bd/pricing', page_title: 'Pricing' }])
    expect([...w.fbq.queue.at(-1)]).toEqual(['track', 'PageView'])
  })
})
