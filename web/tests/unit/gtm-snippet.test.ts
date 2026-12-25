import { describe, expect, it } from 'vitest'
import { gtmSnippet, isGtmWebId, parseServingPath } from '~/utils/gtm-snippet'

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

/** Run the head snippet as a browser would and return the script URL it requests. */
function requestedUrl(head: string, layer = 'dataLayer'): string {
  const js = head.match(/<script>([\s\S]*)<\/script>/)![1]!.replace("'dataLayer','GTM-", `'${layer}','GTM-`)
  const script = { src: '', async: false }
  const document = {
    getElementsByTagName: () => [{ parentNode: { insertBefore: () => {} } }],
    createElement: () => script,
  }
  new Function('window', 'document', js)({}, document)
  return script.src
}

describe('Tag serving path', () => {
  const url = 'https://data.shop.com'

  it('without one, requests gtm.js with the id', () => {
    expect(gtmSnippet(url, 'GTM-ABC1234', '')).toEqual(gtmSnippet(url, 'GTM-ABC1234'))
    const { head } = gtmSnippet(url, 'GTM-ABC1234')
    expect(requestedUrl(head)).toBe(`${url}/gtm.js?id=GTM-ABC1234`)
    expect(requestedUrl(head, 'myLayer')).toBe(`${url}/gtm.js?id=GTM-ABC1234&l=myLayer`)
  })

  it('with one, requests the path without gtm.js or the id', () => {
    const { head, body } = gtmSnippet(`${url}/`, 'GTM-ABC1234', '/abc123')
    expect(requestedUrl(head)).toBe(`${url}/abc123/`)
    expect(requestedUrl(head, 'myLayer')).toBe(`${url}/abc123/?l=myLayer`)
    expect(body).toContain(`src="${url}/ns.html?id=GTM-ABC1234"`)
  })

  it.each([
    ['', ''], ['  / ', ''], ['/gtm.js', ''], [`${url}/gtm.js?id=GTM-ABC1234`, ''],
    ['abc123', '/abc123'], ['/abc123/', '/abc123'], ['/a/b-c_d.js', '/a/b-c_d.js'],
    [`${url}/abc123/?l=x`, '/abc123'], ['https://other.com/abc123/', '/abc123'],
  ])('reads %j as %j', (input, path) => {
    expect(parseServingPath(input, url)).toBe(path)
  })

  it('does not count a path in the server URL itself', () => {
    expect(parseServingPath('https://shop.com/sgtm/abc123/', 'https://shop.com/sgtm/')).toBe('/abc123')
  })

  it.each(["/a';alert(1)//", '/a</script>', '/a b', '/../x', '/a//b', '/a\\b', '/a\nb', '/a%27'])('refuses %j', (bad) => {
    expect(parseServingPath(bad)).toBeNull()
    expect(() => gtmSnippet(url, 'GTM-ABC1234', bad)).toThrow()
  })
})
