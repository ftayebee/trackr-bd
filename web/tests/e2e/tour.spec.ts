import { expect, test } from '@playwright/test'
import { waitForHydration } from './helpers'

test('tour has five tabs and every image has alt and width', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#tour [role=tab]')).toHaveCount(5)
  const bad = await page.locator('#tour img').evaluateAll(els =>
    els.filter(el => !el.getAttribute('alt')?.trim() || !el.getAttribute('width')).map(el => el.outerHTML.slice(0, 80)),
  )
  expect(bad).toEqual([])
})

test('request logs tab says coming soon', async ({ page }) => {
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await page.locator('#tour').getByRole('tab', { name: 'Request logs' }).click()
  await expect(page.locator('#tour').getByText('coming soon')).toBeVisible()
})
