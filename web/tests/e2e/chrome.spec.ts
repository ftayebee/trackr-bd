// The landing page's header (dropdown menus, the mobile menu, frosted on scroll), footer, logo and theme.
import { expect, test, type Page } from '@playwright/test'
import { waitForHydration } from './helpers'
import { LOCALES, makeT, PATHS } from '../messages'
import { NAV } from '../../app/data/landing/nav'

const nav = (page: Page) => page.locator('header [data-testid=main-nav]')
const menuButton = (page: Page, name: string) => nav(page).getByRole('button', { name, exact: true })
const en = makeT('en')

async function open(page: Page, path = '/') {
  await page.goto(path)
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
}

test('the menus are centred on the page, between the logo and the actions', async ({ page }, info) => {
  test.skip(info.project.name === 'mobile', 'the menus are hidden below lg')
  await open(page)
  const box = (await nav(page).boundingBox())!
  const mid = await page.evaluate(() => document.documentElement.clientWidth / 2)
  expect(Math.abs(box.x + box.width / 2 - mid)).toBeLessThanOrEqual(2)
  const logo = (await page.locator('header a[href="/"]').first().boundingBox())!
  const start = (await page.locator('header a[href="/register"]').boundingBox())!
  expect(logo.x + logo.width).toBeLessThan(box.x)
  expect(start.x).toBeGreaterThan(box.x + box.width)
})

test('the header frosts once the page scrolls', async ({ page }) => {
  await open(page)
  await expect(page.locator('header')).toHaveAttribute('data-scrolled', 'false')
  await page.evaluate(() => document.getElementById('journey')!.scrollIntoView())
  await expect(page.locator('header')).toHaveAttribute('data-scrolled', 'true')
})

for (const locale of LOCALES) {
  test(`three menus open on click, one at a time, with every item (${locale})`, async ({ page }, info) => {
    test.skip(info.project.name === 'mobile', 'the menus are hidden below lg')
    const t = makeT(locale)
    await open(page, PATHS[locale])
    await expect(nav(page).getByRole('button')).toHaveCount(NAV.length)
    for (const group of NAV) {
      const button = menuButton(page, t(`header.menu.${group.id}.title`))
      await expect(button).toHaveAttribute('aria-expanded', 'false')
      await button.click()
      await expect(button).toHaveAttribute('aria-expanded', 'true')
      await expect(nav(page).locator('button[aria-expanded=true]')).toHaveCount(1)
      const panel = page.locator(`#${await button.getAttribute('aria-controls')}`)
      await expect(panel.getByRole('link')).toHaveCount(group.items.length)
      for (const item of group.items) {
        await expect(panel.getByRole('link', { name: t(`header.menu.${group.id}.items.${item.id}.label`) })).toBeVisible()
      }
    }
    await expect(nav(page).getByRole('link', { name: t('header.nav.pricing'), exact: true })).toHaveAttribute('href', locale === 'bn' ? '/bn/pricing' : '/pricing')
  })
}

test('a menu closes on a second click, an outside click and when the pointer leaves', async ({ page }, info) => {
  test.skip(info.project.name === 'mobile', 'the menus are hidden below lg')
  await open(page)
  const button = menuButton(page, en('header.menu.product.title'))
  await button.click()
  await expect(button).toHaveAttribute('aria-expanded', 'true')
  await button.click()
  await expect(button).toHaveAttribute('aria-expanded', 'false')

  await button.click()
  await expect(button).toHaveAttribute('aria-expanded', 'true')
  await page.mouse.click(5, 600)
  await expect(button).toHaveAttribute('aria-expanded', 'false')

  // Hovering opens it; the pointer can travel to the panel, and leaving both closes it.
  await button.hover()
  await expect(button).toHaveAttribute('aria-expanded', 'true')
  await page.locator('#nav-menu-product').getByRole('link').first().hover()
  await page.waitForTimeout(400)
  await expect(button).toHaveAttribute('aria-expanded', 'true')
  await page.mouse.move(5, 600)
  await expect(button).toHaveAttribute('aria-expanded', 'false')
})

test('a menu works by keyboard: Enter opens, Tab walks the items, Escape returns to the button', async ({ page }, info) => {
  test.skip(info.project.name === 'mobile', 'the menus are hidden below lg')
  await open(page)
  const product = menuButton(page, en('header.menu.product.title'))
  const links = page.locator('#nav-menu-product').getByRole('link')
  await product.focus()
  await page.keyboard.press('Enter')
  await expect(product).toHaveAttribute('aria-expanded', 'true')
  await page.keyboard.press('Tab')
  await expect(links.first()).toBeFocused()
  await page.keyboard.press('Escape')
  await expect(product).toHaveAttribute('aria-expanded', 'false')
  await expect(product).toBeFocused()

  // Tabbing past the last item leaves the menu, which closes.
  await page.keyboard.press('Enter')
  await expect(links.last()).toBeVisible()
  await links.last().focus()
  await page.keyboard.press('Tab')
  await expect(menuButton(page, en('header.menu.compare.title'))).toBeFocused()
  await expect(product).toHaveAttribute('aria-expanded', 'false')
})

for (const from of ['/', '/bn', '/docs', '/bn/pricing']) {
  test(`every menu link on ${from} leads somewhere that exists`, async ({ page, request }, info) => {
    test.skip(info.project.name !== 'desktop', 'the links are the same in every project')
    await page.goto(from)
    // The panels are in the HTML while closed, so this needs no clicking.
    const hrefs = await nav(page).locator('a').evaluateAll(as => as.map(a => (a as HTMLAnchorElement).href))
    expect(hrefs).toHaveLength(NAV.flatMap(g => g.items).length + 1)
    for (const href of hrefs) {
      const url = new URL(href)
      if (from.startsWith('/bn') && !url.pathname.startsWith('/downloads/')) expect(url.pathname).toMatch(/^\/bn(\/|$)/)
      const res = await request.get(url.pathname)
      expect(res.status(), href).toBe(200)
      if (url.hash) expect(await res.text(), href).toContain(`id="${url.hash.slice(1)}"`)
    }
  })
}

test('the mobile menu is a dialog with every link, and closes by Escape, backdrop and following a link', async ({ page }) => {
  await page.setViewportSize({ width: 600, height: 780 })
  await open(page)
  await expect(nav(page)).toBeHidden()
  const button = page.getByTestId('menu-button')
  const dialog = page.getByRole('dialog', { name: en('header.menuTitle') })
  await button.click()
  await expect(dialog).toBeVisible()
  await expect(dialog).toHaveAttribute('aria-modal', 'true')
  for (const group of NAV) {
    for (const item of group.items) {
      await expect(dialog.getByRole('link', { name: en(`header.menu.${group.id}.items.${item.id}.label`) })).toHaveCount(1)
    }
  }
  await expect(dialog.locator('a[href="/pricing"]')).toHaveText(en('header.nav.pricing'))
  await expect(dialog.getByTestId('lang-switch')).toBeVisible()
  await expect(dialog.locator('a[href="/login"]')).toBeVisible()
  await expect(dialog.locator('a[href="/register"]')).toBeVisible()
  expect(await page.evaluate(() => getComputedStyle(document.documentElement).overflow)).toBe('hidden')

  // Focus stays inside, both ways round.
  const close = dialog.getByRole('button', { name: en('header.closeMenu') })
  const last = dialog.locator('a[href="/register"]')
  await page.keyboard.press('Tab')
  await expect(close).toBeFocused()
  await page.keyboard.press('Shift+Tab')
  await expect(last).toBeFocused()
  await page.keyboard.press('Tab')
  await expect(close).toBeFocused()

  await page.keyboard.press('Escape')
  await expect(dialog).toHaveCount(0)
  await expect(button).toBeFocused()

  await button.click()
  await expect(dialog).toBeVisible()
  await page.mouse.click(20, 400)
  await expect(dialog).toHaveCount(0)

  await button.click()
  await dialog.getByRole('link', { name: en('header.menu.product.items.dns.label') }).click()
  await expect(page).toHaveURL(/#dns$/)
  await expect(dialog).toHaveCount(0)
  expect(await page.evaluate(() => document.documentElement.style.overflow)).toBe('')
  await expect(page.locator('#dns-title')).toBeInViewport()
})

test('the header fits narrow phones with the mark, the toggle, Start free and the menu button', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 700 })
  for (const path of Object.values(PATHS)) {
    await page.goto(path)
    const header = page.locator('header')
    await expect(header.getByTestId('lang-switch')).toBeVisible()
    await expect(header.locator('a[href="/register"]')).toBeVisible()
    await expect(header.getByTestId('menu-button')).toBeInViewport({ ratio: 1 })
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
