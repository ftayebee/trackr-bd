// The landing page's header (centred section nav with scroll-spy, frosted on scroll), footer, logo and theme.
import { expect, test } from '@playwright/test'
import { waitForHydration } from './helpers'
import { LOCALES, makeT, PATHS } from '../messages'

const nav = (page: import('@playwright/test').Page) => page.locator('header [data-testid=section-nav]')

test('the section nav is centred on the page, between the logo and the actions', async ({ page }, info) => {
  test.skip(info.project.name === 'mobile', 'the section nav is hidden below lg')
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  const box = (await nav(page).boundingBox())!
  const mid = await page.evaluate(() => document.documentElement.clientWidth / 2)
  expect(Math.abs(box.x + box.width / 2 - mid)).toBeLessThanOrEqual(2)
  const logo = (await page.locator('header a[href="/"]').first().boundingBox())!
  const start = (await page.locator('header a[href="/register"]').boundingBox())!
  expect(logo.x + logo.width).toBeLessThan(box.x)
  expect(start.x).toBeGreaterThan(box.x + box.width)
})

test('the active nav link and its indicator follow scrolling', async ({ page }, info) => {
  test.skip(info.project.name === 'mobile', 'the section nav is hidden below lg')
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await expect(nav(page).locator('a[aria-current]')).toHaveCount(0)
  await expect(page.locator('header')).toHaveAttribute('data-scrolled', 'false')

  const indicator = nav(page).getByTestId('nav-indicator')
  const sitsUnder = async (label: string) => {
    const link = (await nav(page).getByRole('link', { name: label }).boundingBox())!
    const pill = (await indicator.boundingBox())!
    return Math.abs(pill.x - link.x) <= 1 && Math.abs(pill.width - link.width) <= 1
  }

  for (const [id, label] of [['plans', 'Plans'], ['tour', 'Product'], ['journey', 'How a hit travels'], ['compare', 'Compare']] as const) {
    await page.evaluate(i => document.getElementById(i)!.scrollIntoView(), id)
    await expect(nav(page).locator('a[aria-current="location"]')).toHaveText(label)
    await expect(nav(page).locator('a[aria-current]')).toHaveCount(1)
    await expect.poll(() => sitsUnder(label), { message: `indicator under ${label}` }).toBe(true)
    await expect(indicator).toHaveClass(/opacity-100/)
  }
  await expect(page.locator('header')).toHaveAttribute('data-scrolled', 'true')

  // Between linked sections (DNS diagnostics) nothing is current, and the indicator fades out.
  await page.evaluate(() => document.getElementById('dns')!.scrollIntoView())
  await expect(nav(page).locator('a[aria-current]')).toHaveCount(0)
  await expect(indicator).toHaveClass(/opacity-0/)
})

test('the header fits narrow phones with the mark, the toggle and Start free', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 700 })
  for (const path of Object.values(PATHS)) {
    await page.goto(path)
    const header = page.locator('header')
    await expect(header.getByTestId('lang-switch')).toBeVisible()
    await expect(header.locator('a[href="/register"]')).toBeVisible()
    await expect(header.locator('img[alt="Trackr BD"]:visible')).toHaveCount(1)
    const overflow = await header.evaluate(h => h.scrollWidth - h.clientWidth)
    expect(overflow).toBeLessThanOrEqual(0)
  }
})

for (const locale of LOCALES) {
  test(`footer renders its link columns and legal row (${locale})`, async ({ page }) => {
    const t = makeT(locale)
    await page.goto(PATHS[locale])
    const footer = page.locator('footer')
    // The page's own closing CTA sits right above, so the footer has none of its own.
    await expect(footer.getByTestId('footer-cta')).toHaveCount(0)
    for (const key of ['product', 'compare', 'resources', 'account']) {
      await expect(footer.getByRole('navigation', { name: t(`footer.${key}`) })).toBeVisible()
    }
    for (const key of ['journey', 'tour', 'integrations', 'plans', 'compare', 'migrate', 'security', 'faq']) {
      await expect(footer.getByRole('link', { name: t(`footer.links.${key}`), exact: true })).toHaveCount(1)
    }
    await expect(footer.getByRole('navigation', { name: t('footer.account') }).locator('a[href="/login"]')).toHaveText(t('common.signIn'))
    await expect(footer).toContainText(t('footer.copyright', { year: new Date().getFullYear() }))
    await expect(footer).toContainText(t('footer.trademark'))
    await expect(footer.getByTestId('lang-switch')).toBeVisible()
    await expect(footer.locator('img[alt="Trackr BD"]')).toHaveCount(1)
  })
}

test('the landing page is light, whatever the OS colour scheme', async ({ browser }) => {
  for (const colorScheme of ['dark', 'light'] as const) {
    const context = await browser.newContext({ colorScheme })
    const page = await context.newPage()
    await page.goto('/')
    const { bg, scheme } = await page.evaluate(() => {
      const s = getComputedStyle(document.documentElement)
      return { bg: s.backgroundColor, scheme: s.colorScheme }
    })
    expect(scheme).toBe('light')
    expect(bg).toBe('rgb(247, 249, 250)')
    await context.close()
  }
})

test('the logo and favicons are served', async ({ request, page }) => {
  await page.goto('/')
  const header = page.locator('header img[alt="Trackr BD"]:visible')
  await expect(header).toHaveCount(1)
  await expect(header).toHaveAttribute('width', /\d+/)
  await expect(header).toHaveAttribute('height', /\d+/)
  for (const href of await page.locator('link[rel=icon], link[rel=apple-touch-icon]').evaluateAll(ls => ls.map(l => l.getAttribute('href')!))) {
    expect((await request.get(href)).status(), href).toBe(200)
  }
  expect(await page.locator('link[rel=icon][href="/favicon.ico"]').count()).toBe(1)
})
