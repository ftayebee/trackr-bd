import { expect, test } from '@playwright/test'
import { waitForHydration } from './helpers'

test('a messy URL in the hero form lands on /register with a clean site', async ({ page }) => {
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await page.locator('#hero-site').fill('https://www.Shop.com/x')
  await page.locator('form:has(#hero-site) button[type=submit]').click()
  // Only the URL is asserted, at commit: no API runs during e2e, so the register page's load event may never fire.
  await page.waitForURL('**/register?site=shop.com', { waitUntil: 'commit' })
})

test('an email address shows the inline error and stays on /', async ({ page }) => {
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await page.locator('#hero-site').fill('me@shop.com')
  await page.locator('form:has(#hero-site) button[type=submit]').click()
  await expect(page.getByText(/That looks like an email address/)).toBeVisible()
  expect(new URL(page.url()).pathname).toBe('/')
})

test('anchor jump keeps heading below header', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'desktop', 'the section nav is hidden below lg')
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await page.getByRole('navigation', { name: 'Sections' }).getByRole('link', { name: 'Plans' }).click()
  await expect(page).toHaveURL(/#plans$/)
  await page.waitForTimeout(500)
  const box = await page.locator('#plans-title').boundingBox()
  expect(box!.y).toBeGreaterThanOrEqual(64)
})
