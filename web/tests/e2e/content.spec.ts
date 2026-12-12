import { expect, test } from '@playwright/test'
import { SOURCES } from '../../app/data/landing/sources'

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
