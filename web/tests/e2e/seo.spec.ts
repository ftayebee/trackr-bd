import { test, expect } from '@playwright/test'
import { FAQ } from '../../app/data/landing/faq'

test.describe('SEO on the built landing page', () => {
  test('JSON-LD parses, has FAQPage and one Question per FAQ item', async ({ page }) => {
    await page.goto('/')
    const raw = await page.locator('script[type="application/ld+json"]').allTextContents()
    expect(raw.length).toBeGreaterThan(0)
    const text = raw.join('\n')
    const docs = raw.map(r => JSON.parse(r))
    expect(text).toContain('"FAQPage"')
    const questions = (text.match(/"@type":\s*"Question"/g) ?? []).length
    expect(questions).toBe(FAQ.length)
    expect(docs.length).toBeGreaterThan(0)
  })

  test('each Question answer equals the visible FAQ answer', async ({ page }) => {
    await page.goto('/')
    const raw = await page.locator('script[type="application/ld+json"]').allTextContents()
    const nodes = raw.flatMap(r => JSON.parse(r)['@graph'] ?? []).filter((n: { '@type': string }) => n['@type'] === 'Question')
    const visible = await page.locator('#faq details > p').allTextContents()
    expect(nodes.map((n: { acceptedAnswer: { text: string } }) => n.acceptedAnswer.text)).toEqual(visible.map(t => t.trim()))
  })

  test('og:image resolves to a 200 image/png', async ({ page, request }) => {
    await page.goto('/')
    const url = await page.locator('meta[property="og:image"]').getAttribute('content')
    expect(url).toBeTruthy()
    const res = await request.get(new URL(url!).pathname)
    expect(res.status()).toBe(200)
    expect(res.headers()['content-type']).toContain('image/png')
  })

  test('description never mentions auto-upgrade', async ({ page }) => {
    await page.goto('/')
    const d = await page.locator('meta[name="description"]').first().getAttribute('content')
    expect(d?.toLowerCase()).not.toContain('auto-upgrade')
  })

  test('sitemap lists / and not /app', async ({ request }, info) => {
    test.skip(info.project.name !== 'desktop', 'static resource, checked once')
    const res = await request.get('/sitemap.xml')
    expect(res.status()).toBe(200)
    const xml = await res.text()
    const paths = [...xml.matchAll(/<loc>([^<]+)<\/loc>/g)].map(m => new URL(m[1]).pathname)
    expect(paths).toContain('/')
    expect(paths.filter(p => p.startsWith('/app'))).toEqual([])
    expect(xml).toContain('https://trackr.bd/')
    expect(xml).not.toContain('__tabs-fixture')
  })

  test('robots.txt disallows /app', async ({ request }, info) => {
    test.skip(info.project.name !== 'desktop', 'static resource, checked once')
    const res = await request.get('/robots.txt')
    expect(res.status()).toBe(200)
    expect(await res.text()).toMatch(/Disallow:\s*\/app/)
  })

  test('/login is noindex', async ({ request }, info) => {
    test.skip(info.project.name !== 'desktop', 'server header, checked once')
    const res = await request.get('/login')
    expect(res.headers()['x-robots-tag']).toContain('noindex')
  })
})
