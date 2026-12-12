import { expect, test } from '@playwright/test'
import { collectConsoleErrors } from './helpers'

test('landing page loads with one h1 and no console errors', async ({ page }) => {
  const errors = collectConsoleErrors(page)
  const res = await page.goto('/')
  expect(res?.status()).toBe(200)
  await expect(page.locator('h1')).toHaveCount(1)
  await expect(page.locator('h1')).toHaveText(/Your tags, on your domain/)
  await page.waitForLoadState('networkidle')
  expect(errors).toEqual([])
})

test('the hero h1 is in the server-rendered HTML', async ({ request }) => {
  const res = await request.get('/')
  expect(res.status()).toBe(200)
  expect(await res.text()).toMatch(/Your tags, on your domain/)
})
