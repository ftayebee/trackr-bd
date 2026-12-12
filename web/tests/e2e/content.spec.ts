import { expect, test } from '@playwright/test'
import { SOURCES } from '../../app/data/landing/sources'
import { COMPARE } from '../../app/data/landing/compare'

test('problem section links to its three sources', async ({ page }) => {
  await page.goto('/')
  const hrefs = await page.locator('#problem a').evaluateAll(els => els.map(e => (e as HTMLAnchorElement).href))
  expect(hrefs.sort()).toEqual(Object.values(SOURCES).map(s => s.url).sort())
})

test('journey has five steps', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#journey ol > li')).toHaveCount(5)
})

test('every section has an id and a resolving aria-labelledby', async ({ page }) => {
  await page.goto('/')
  const bad = await page.locator('main section').evaluateAll(els =>
    els.filter((el) => {
      const by = el.getAttribute('aria-labelledby')
      return !el.id || !by || !document.getElementById(by)
    }).map(el => el.id || el.outerHTML.slice(0, 60)),
  )
  expect(bad).toEqual([])
})

test('dns showcase has five scenario tabs and CAA shows letsencrypt', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#dns [role=tab]')).toHaveCount(5)
  await page.locator('#dns [role=tab]', { hasText: 'CAA' }).click()
  await expect(page.locator('#dns [role=tabpanel]:visible')).toContainText('letsencrypt.org')
})

test('how-it-works shows timings and domain states', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#how')).toContainText('about 2 min + DNS propagation')
  await expect(page.locator('#how')).toContainText('data.example.com')
  await expect(page.locator('#how [data-testid=domain-states] > li')).toHaveCount(4)
})

test('limits section states the policy, not the old soft-block copy, and cites four sources', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#limits')).toContainText('110%')
  await expect(page.locator('#limits')).not.toContainText('100% → soft block')
  await expect(page.locator('#limits a[href^="http"]')).toHaveCount(4)
})

test('security section lists the audit log', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#security')).toContainText('Audit log')
})

test('integrations lists nine names and personas has four tabs', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#integrations [data-testid=integration]')).toHaveCount(9)
  await expect(page.locator('#integrations')).toContainText('Meta Conversions API')
  await expect(page.locator('#who [role=tab]')).toHaveCount(4)
})

test('compare table has 4 data columns, 5 rows, a dated caption and external sources', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#compare table thead th[scope=col]')).toHaveCount(5)
  await expect(page.locator('#compare table tbody tr')).toHaveCount(5)
  await expect(page.locator('#compare table tbody th[scope=row]')).toHaveCount(5)
  await expect(page.locator('#compare caption')).toContainText(COMPARE.checkedOn)
  expect(await page.locator('#compare a[href^="http"]').count()).toBeGreaterThanOrEqual(3)
  await expect(page.locator('#compare table tbody tr').nth(3)).toContainText('110%')
})

test('migration has three steps', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#migrate ol > li')).toHaveCount(3)
})

test('plans sizing slider recommends Free at the minimum and a custom plan at the maximum', async ({ page }) => {
  await page.goto('/')
  const slider = page.getByLabel(/Monthly visitors/)
  const output = page.locator('#plans output')
  await slider.fill('0')
  await expect(output).toContainText('Free')
  await expect(slider).toHaveAttribute('aria-valuetext', '1,000 visitors per month')
  await slider.fill('100')
  await expect(output).toContainText('Custom plan at launch')
  await expect(page.locator('#plans details')).toContainText('counts as one request')
})
