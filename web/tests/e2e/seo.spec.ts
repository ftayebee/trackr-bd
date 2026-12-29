import { test, expect } from '@playwright/test'
import { FAQ_IDS } from '../../app/data/landing/faq'
import { DOC_STEPS } from '../../app/data/docs/steps'
import { LOCALES, makeT, PATHS } from '../messages'

test.describe('SEO on the built landing page', () => {
  for (const locale of LOCALES) {
    test(`docs page has its language, canonical and hreflang (${locale})`, async ({ page }) => {
      const prefix = locale === 'bn' ? '/bn' : ''
      await page.goto(`${prefix}/docs/connect-domain`)
      await expect(page.locator('html')).toHaveAttribute('lang', locale)
      await expect(page.locator('h1')).toHaveText(makeT(locale)('docs.steps.domain.title'))
      await expect(page.locator('link[rel=canonical]')).toHaveAttribute('href', `https://trackr.bd${prefix}/docs/connect-domain`)
      const alternates = await page.locator('link[rel=alternate][hreflang]').evaluateAll(els =>
        Object.fromEntries(els.map(e => [e.getAttribute('hreflang'), e.getAttribute('href')])))
      expect(alternates).toEqual({
        'en': 'https://trackr.bd/docs/connect-domain',
        'bn': 'https://trackr.bd/bn/docs/connect-domain',
        'x-default': 'https://trackr.bd/docs/connect-domain',
      })
    })
  }

  for (const locale of LOCALES) {
    test(`JSON-LD parses, has FAQPage and one Question per FAQ item (${locale})`, async ({ page }) => {
      await page.goto(PATHS[locale])
      const raw = await page.locator('script[type="application/ld+json"]').allTextContents()
      expect(raw.length).toBeGreaterThan(0)
      const text = raw.join('\n')
      const docs = raw.map(r => JSON.parse(r))
      expect(text).toContain('"FAQPage"')
      const questions = (text.match(/"@type":\s*"Question"/g) ?? []).length
      expect(questions).toBe(FAQ_IDS.length)
      expect(docs.length).toBeGreaterThan(0)
    })

    test(`each Question and answer equals the visible FAQ text (${locale})`, async ({ page }) => {
      await page.goto(PATHS[locale])
      const raw = await page.locator('script[type="application/ld+json"]').allTextContents()
      const nodes = raw.flatMap(r => JSON.parse(r)['@graph'] ?? []).filter((n: { '@type': string }) => n['@type'] === 'Question')
      const visibleQ = await page.locator('#faq details summary h3').allTextContents()
      const visibleA = await page.locator('#faq details > p').allTextContents()
      expect(nodes.map((n: { name: string }) => n.name)).toEqual(visibleQ.map(t => t.trim()))
      expect(nodes.map((n: { acceptedAnswer: { text: string } }) => n.acceptedAnswer.text)).toEqual(visibleA.map(t => t.trim()))
      // And it is this page's language: the first question is the one from this locale's messages.
      expect(visibleQ[0]!.trim()).toBe(makeT(locale)('faq.items.whatIs.q'))
    })

    test(`title, description and og:locale are in the page's language (${locale})`, async ({ page }) => {
      const t = makeT(locale)
      await page.goto(PATHS[locale])
      await expect(page).toHaveTitle(t('meta.title'))
      await expect(page.locator('meta[name="description"]')).toHaveAttribute('content', t('meta.description'))
      await expect(page.locator('meta[property="og:locale"]')).toHaveAttribute('content', locale === 'bn' ? 'bn_BD' : 'en_US')
      await expect(page.locator('html')).toHaveAttribute('lang', locale)
    })

    test(`canonical and hreflang alternates (${locale})`, async ({ page }) => {
      await page.goto(PATHS[locale])
      await expect(page.locator('link[rel=canonical]')).toHaveAttribute('href', locale === 'bn' ? 'https://trackr.bd/bn' : 'https://trackr.bd/')
      const alternates = await page.locator('link[rel=alternate][hreflang]').evaluateAll(els =>
        Object.fromEntries(els.map(e => [e.getAttribute('hreflang'), e.getAttribute('href')])))
      expect(alternates).toEqual({ 'en': 'https://trackr.bd/', 'bn': 'https://trackr.bd/bn', 'x-default': 'https://trackr.bd/' })
    })
  }

  for (const locale of LOCALES) test(`og:image resolves to a 200 image/png (${locale})`, async ({ page, request }) => {
    await page.goto(PATHS[locale])
    const url = await page.locator('meta[property="og:image"]').getAttribute('content')
    expect(url).toBeTruthy()
    const res = await request.get(new URL(url!).pathname)
    expect(res.status()).toBe(200)
    expect(res.headers()['content-type']).toContain('image/png')
  })

  for (const locale of LOCALES) test(`description never mentions auto-upgrade (${locale})`, async ({ page }) => {
    await page.goto(PATHS[locale])
    const d = await page.locator('meta[name="description"]').first().getAttribute('content')
    expect(d?.toLowerCase()).not.toContain('auto-upgrade')
  })

  test('sitemap lists /, /bn, the pricing page and the docs in both languages, and not /app', async ({ request }, info) => {
    test.skip(info.project.name !== 'desktop', 'static resource, checked once')
    const res = await request.get('/sitemap.xml')
    expect(res.status()).toBe(200)
    const xml = await res.text()
    const paths = [...xml.matchAll(/<loc>([^<]+)<\/loc>/g)].map(m => new URL(m[1]).pathname)
    expect(paths).toContain('/')
    expect(paths).toContain('/bn')
    expect(paths).toContain('/pricing')
    expect(paths).toContain('/bn/pricing')
    // Only the pricing page and the docs exist in Bangla below /bn (see pages:extend in nuxt.config.ts).
    expect(paths.filter(p => p.startsWith('/bn/') && p !== '/bn/pricing' && !p.startsWith('/bn/docs'))).toEqual([])
    for (const step of DOC_STEPS) {
      expect(paths).toContain(`/docs/${step.slug}`)
      expect(paths).toContain(`/bn/docs/${step.slug}`)
    }
    expect(paths).toContain('/docs')
    expect(paths).toContain('/bn/docs')
    expect(xml).toContain('<xhtml:link rel="alternate" href="https://trackr.bd/bn" hreflang="bn" />')
    expect(xml).toContain('<xhtml:link rel="alternate" href="https://trackr.bd/" hreflang="x-default" />')
    expect(paths.filter(p => p.startsWith('/app'))).toEqual([])
    expect(xml).toContain('https://trackr.bd/')
    expect(xml).not.toContain('__tabs-fixture')
  })

  test('robots.txt disallows only /app, /admin and the test fixture, not the auth screens', async ({ request }, info) => {
    test.skip(info.project.name !== 'desktop', 'static resource, checked once')
    const res = await request.get('/robots.txt')
    expect(res.status()).toBe(200)
    const disallowed = [...(await res.text()).matchAll(/^Disallow:\s*(\S+)/gim)].map(m => m[1]).sort()
    expect(disallowed).toEqual(['/__tabs-fixture', '/admin', '/app'])
  })

  test('the title is exactly the SEO title, with no site-name suffix', async ({ page }) => {
    await page.goto('/')
    await expect(page).toHaveTitle('Trackr: server-side GTM hosting on your own domain')
  })

  test('console pages keep their own title, with no doubled brand', async ({ page }) => {
    await page.goto('/register')
    await expect(page).toHaveTitle(/· Trackr$/)
    await expect(page).not.toHaveTitle(/\| Trackr/)
  })

  test('auth screens are noindex and out of the sitemap', async ({ request }, info) => {
    test.skip(info.project.name !== 'desktop', 'server header, checked once')
    for (const path of ['/login', '/register', '/forgot-password', '/reset-password', '/verify-email', '/two-factor', '/unsubscribe']) {
      const res = await request.get(path)
      expect(res.headers()['x-robots-tag'], path).toContain('noindex')
    }
    const xml = await (await request.get('/sitemap.xml')).text()
    for (const path of ['/login', '/register', '/forgot-password', '/reset-password', '/verify-email', '/two-factor', '/invitations', '/unsubscribe']) {
      expect(xml, path).not.toContain(`trackr.bd${path}`)
    }
  })
})
