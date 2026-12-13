import { describe, expect, it } from 'vitest'
import { gtmSnippet, isGtmWebId } from '~/utils/gtm-snippet'

describe('first-party GTM snippet', () => {
  const s = gtmSnippet('https://data.shop.com', 'GTM-ABC1234')

  it('loads gtm.js and ns.html from the server URL', () => {
    expect(s.head).toContain("'https://data.shop.com/gtm.js?id='+i+dl")
    expect(s.head).toContain("'GTM-ABC1234'")
    expect(s.body).toContain('src="https://data.shop.com/ns.html?id=GTM-ABC1234"')
    expect(s.head.startsWith('<!-- Google Tag Manager')).toBe(true)
    expect(s.body.startsWith('<!-- Google Tag Manager (noscript)')).toBe(true)
  })

  it('never points at googletagmanager.com', () => {
    expect(s.head + s.body).not.toContain('googletagmanager.com')
  })

  it('drops a trailing slash on the server URL', () => {
    expect(gtmSnippet('https://data.shop.com/', 'GTM-ABC1234').body).toContain('https://data.shop.com/ns.html')
  })

  it('rejects anything that is not a GTM web container id', () => {
    for (const bad of ['', 'G-ABC1234', 'GTM-abc', "GTM-ABC1234'+alert(1)+'", 'GTM-ABC', 'GTM-ABCDEFGHIJK']) {
      expect(isGtmWebId(bad)).toBe(false)
      expect(() => gtmSnippet('https://data.shop.com', bad)).toThrow()
    }
    expect(isGtmWebId(' gtm-abc1234 '.trim().toUpperCase())).toBe(true)
  })
})
