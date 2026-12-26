import { expect, test } from '@playwright/test'
import { collectConsoleErrors, waitForHydration } from './helpers'
import { flatten, LOCALES, makeT, MESSAGES, PATHS } from '../messages'

const BENGALI_FONT = /noto-sans-bengali/

test('/bn renders in Bangla with lang="bn", one h1 and no console errors', async ({ page }) => {
  const errors = collectConsoleErrors(page)
  const res = await page.goto('/bn')
  expect(res?.status()).toBe(200)
  await expect(page.locator('html')).toHaveAttribute('lang', 'bn')
  await expect(page.locator('h1')).toHaveCount(1)
  await expect(page.locator('h1')).toContainText(makeT('bn')('hero.titleLead'))
  await page.waitForLoadState('networkidle')
  expect(errors).toEqual([])
})

test('the language toggle round-trips between / and /bn and marks the current side', async ({ page }) => {
  await page.goto('/')
  await waitForHydration(page)
  const toggle = page.locator('header [data-testid=lang-switch]')
  await expect(toggle).toHaveAttribute('role', 'group')
  await expect(toggle).toHaveAccessibleName('Language')
  const en = toggle.locator('a[data-locale=en]')
  const bn = toggle.locator('a[data-locale=bn]')
  await expect(en).toHaveText('EN')
  await expect(bn).toHaveText('বাং')
  await expect(en).toHaveAttribute('aria-current', 'true')
  await expect(bn).not.toHaveAttribute('aria-current', /.*/)
  await expect(bn).toHaveAttribute('hreflang', 'bn')
  await expect(bn).toHaveAttribute('lang', 'bn')
  await expect(bn).toHaveAttribute('href', '/bn')
  await expect(bn).toHaveAccessibleName('বাংলা')
  await expect(en).toHaveAccessibleName('English')
  await expect(toggle.getByTestId('lang-thumb')).not.toHaveClass(/translate-x-full/)
  await bn.click()
  await expect(page).toHaveURL(/\/bn$/)
  await expect(page.locator('html')).toHaveAttribute('lang', 'bn')

  const toggleBn = page.locator('header [data-testid=lang-switch]')
  await expect(toggleBn).toHaveAccessibleName('ভাষা')
  await expect(toggleBn.locator('a[data-locale=bn]')).toHaveAttribute('aria-current', 'true')
  await expect(toggleBn.locator('a[data-locale=en]')).not.toHaveAttribute('aria-current', /.*/)
  await expect(toggleBn.getByTestId('lang-thumb')).toHaveClass(/translate-x-full/)
  const toEn = toggleBn.locator('a[data-locale=en]')
  await expect(toEn).toHaveAttribute('hreflang', 'en')
  await expect(toEn).toHaveAttribute('lang', 'en')
  await toEn.click()
  await expect(page).toHaveURL(/:\d+\/$/)
  await expect(page.locator('html')).toHaveAttribute('lang', 'en')
})

test('clicking the current language stays on the page', async ({ page }) => {
  await page.goto('/bn')
  await waitForHydration(page)
  await page.locator('header [data-testid=lang-switch] a[data-locale=bn]').click()
  await page.waitForTimeout(400)
  expect(new URL(page.url()).pathname).toBe('/bn')
})

test('the footer has the language toggle too, and it works by keyboard', async ({ page }) => {
  await page.goto('/bn')
  const link = page.locator('footer [data-testid=lang-switch] a[data-locale=en]')
  await expect(link).toHaveAttribute('href', '/')
  await link.focus()
  await expect(link).toBeFocused()
  await page.keyboard.press('Enter')
  await expect(page).toHaveURL(/:\d+\/$/)
})

test('the language toggle works without JavaScript (plain links)', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false })
  const page = await context.newPage()
  await page.goto('/')
  await page.locator('header [data-testid=lang-switch] a[data-locale=bn]').click()
  await expect(page).toHaveURL(/\/bn$/)
  await expect(page.locator('html')).toHaveAttribute('lang', 'bn')
  await context.close()
})

for (const locale of LOCALES) {
  test(`no raw message keys or placeholders are visible on ${PATHS[locale]}`, async ({ page }) => {
    await page.goto(PATHS[locale])
    await page.waitForLoadState('networkidle')
    await waitForHydration(page)
    // Open everything that is collapsed or in a hidden tab panel, so its text is checked too.
    const text = await page.evaluate(() => {
      document.querySelectorAll('details').forEach(d => d.setAttribute('open', ''))
      document.querySelectorAll('[role=tabpanel][hidden]').forEach(p => p.removeAttribute('hidden'))
      return document.body.innerText
    })
    const keys = flatten(MESSAGES.en).map(([k]) => k)
    expect(keys.filter(k => text.includes(k))).toEqual([])
    // {id} is the literal placeholder in the example built-in URL (https://{id}.global.trk.example.com).
    expect(text.match(/\{(?!id\})\w+\}/g) ?? []).toEqual([])
  })
}

test('/bn has no leftover English copy in its headings', async ({ page }) => {
  await page.goto('/bn')
  const en = new Set(flatten(MESSAGES.en).map(([, v]) => v))
  const bn = new Set(flatten(MESSAGES.bn).map(([, v]) => v))
  // A plan card's heading is the plan's name from the price list, not site copy.
  const headings = await page.locator('main h2, main h3').evaluateAll(els =>
    els.filter(el => !el.closest('[data-plan]')).map(el => el.textContent!.trim()),
  )
  expect(headings.length).toBeGreaterThan(14) // the filter leaves the page's own headings in
  // A heading that is English-only copy (in en.json but not also in bn.json, like a product name) is untranslated.
  expect(headings.filter(h => en.has(h) && !bn.has(h))).toEqual([])
})

test('the Bengali font is requested on /bn and never on /', async ({ page }) => {
  const fonts: string[] = []
  page.on('request', (r) => { if (r.resourceType() === 'font') fonts.push(r.url()) })
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await page.mouse.wheel(0, 20000) // scroll the whole page so every section paints
  await page.waitForLoadState('networkidle')
  expect(fonts.filter(u => BENGALI_FONT.test(u))).toEqual([])

  fonts.length = 0
  await page.goto('/bn')
  await page.waitForLoadState('networkidle')
  expect(fonts.filter(u => BENGALI_FONT.test(u)).length).toBeGreaterThan(0)
})

test('/ has no Bengali font preload and no Bangla messages; /bn preloads the font', async ({ request }) => {
  const en = await (await request.get('/')).text()
  expect(en).not.toMatch(/<link[^>]+rel="preload"[^>]+noto-sans-bengali/)
  expect(en).not.toContain(makeT('bn')('hero.titleLead'))
  expect(en).not.toContain('/bn/messages.json')
  const bn = await (await request.get('/bn')).text()
  expect(bn).toMatch(/<link[^>]+rel="preload"[^>]+noto-sans-bengali/)
})

test('only the page\'s own messages are fetched', async ({ page }) => {
  const urls: string[] = []
  page.on('request', r => urls.push(r.url()))
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  expect(urls.filter(u => u.includes('/bn/messages.json'))).toEqual([])
  urls.length = 0
  await page.goto('/bn')
  await page.waitForLoadState('networkidle')
  expect(urls.filter(u => u.includes('/en/messages.json'))).toEqual([])
})

test('the /bn domain form still hands off to /register?site=', async ({ page }) => {
  await page.goto('/bn')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await page.locator('#hero-site').fill('https://www.Shop.com/x')
  await page.locator('form:has(#hero-site) button[type=submit]').click()
  await page.waitForURL('**/register?site=shop.com', { waitUntil: 'commit' })
})

test('the /bn domain form shows its errors in Bangla', async ({ page }) => {
  await page.goto('/bn')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await page.locator('#hero-site').fill('me@shop.com')
  await page.locator('form:has(#hero-site) button[type=submit]').click()
  await expect(page.locator('#hero-site-error')).toHaveText(makeT('bn')('domainForm.errors.email'))
  expect(new URL(page.url()).pathname).toBe('/bn')
})

test('the /bn plans estimate updates in Bangla after hydration', async ({ page }) => {
  await page.goto('/bn')
  await waitForHydration(page)
  const t = makeT('bn')
  const slider = page.getByLabel(new RegExp(t('plans.visitors')))
  await slider.fill('100')
  await expect(page.locator('#plans output')).toContainText(t('plans.customPlan'))
  await expect(slider).toHaveAttribute('aria-valuetext', t('plans.visitorsValue', { n: '2,000,000' }))
})

test('auth and dashboard routes stay English-only: no /bn copies', async ({ request }, info) => {
  test.skip(info.project.name !== 'desktop', 'server routes, checked once')
  for (const path of ['/bn/login', '/bn/register', '/bn/app', '/bn/forgot-password']) {
    expect((await request.get(path)).status(), path).toBe(404)
  }
  const login = await (await request.get('/login')).text()
  expect(login).toMatch(/<html[^>]*lang="en"/)
})
