import { expect, test } from '@playwright/test'

test('clicking a tab shows its panel and hides the others', async ({ page }) => {
  await page.goto('/__tabs-fixture')
  await expect(page.getByRole('tab', { name: 'Tab one' })).toHaveAttribute('aria-selected', 'true')
  await page.getByRole('tab', { name: 'Tab two' }).click()
  await expect(page.getByText('Panel two')).toBeVisible()
  await expect(page.getByText('Panel one')).toBeHidden()
})

test('ArrowRight moves focus and selection to the next tab', async ({ page }) => {
  await page.goto('/__tabs-fixture')
  await page.waitForLoadState('networkidle')
  await page.getByRole('tab', { name: 'Tab one' }).focus()
  await page.keyboard.press('ArrowRight')
  const second = page.getByRole('tab', { name: 'Tab two' })
  await expect(second).toBeFocused()
  await expect(second).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByText('Panel two')).toBeVisible()
})

test('first panel visible with javaScriptEnabled:false', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false })
  const page = await context.newPage()
  await page.goto('http://localhost:3100/__tabs-fixture')
  await expect(page.getByText('Panel one')).toBeVisible()
  await expect(page.getByText('Panel two')).toBeHidden()
  await expect(page.getByText('Panel three')).toBeHidden()
  await context.close()
})

test('focus ring stays inside the scrolling tablist', async ({ page }, testInfo) => {
  await page.goto('/__tabs-fixture')
  await page.waitForLoadState('networkidle')
  await page.getByRole('tab', { name: 'Tab one' }).focus()
  await page.keyboard.press('ArrowRight')
  await page.keyboard.press('ArrowLeft')
  const tab = page.getByRole('tab', { name: 'Tab one' })
  await expect(tab).toBeFocused()
  const offset = await tab.evaluate(el => Number.parseFloat(getComputedStyle(el).outlineOffset))
  expect(offset).toBeLessThanOrEqual(0)
  await page.getByRole('tablist').screenshot({ path: testInfo.outputPath('focused-tab.png') })
})
