import { expect, test } from '@playwright/test'
import { REGIONS, regionLabel } from '../../app/data/landing/regions'
import { LOCALES, makeT, PATHS } from '../messages'

test('how-it-works screenshot is lazy, sized and described', async ({ page }) => {
  await page.goto('/')
  const imgs = page.locator('#how img')
  await expect(imgs).toHaveCount(1)
  const img = imgs.first()
  await expect(img).toHaveAttribute('loading', 'lazy')
  await expect(img).toHaveAttribute('width', '1440')
  await expect(img).toHaveAttribute('height', '900')
  expect((await img.getAttribute('alt'))?.length ?? 0).toBeGreaterThan(40)
})

test('hero dashboard preview is lazy, sized, described and labelled as example data', async ({ page }) => {
  await page.goto('/')
  const shot = page.getByTestId('hero-shot')
  const img = shot.locator('img')
  await expect(img).toHaveCount(1)
  await expect(img).toHaveAttribute('loading', 'lazy')
  await expect(img).toHaveAttribute('width', '1440')
  await expect(img).toHaveAttribute('height', '1118')
  expect((await img.getAttribute('alt'))?.length ?? 0).toBeGreaterThan(40)
  await expect(shot).toContainText('example data')
})

test('every image on the page has alt text and a width', async ({ page }) => {
  await page.goto('/')
  const bad = await page.locator('main img').evaluateAll(els =>
    els.filter(el => el.getAttribute('alt') === null || !el.getAttribute('width')).map(el => el.outerHTML.slice(0, 80)),
  )
  expect(bad).toEqual([])
})

test('problem icons and persona illustrations are decorative', async ({ page }) => {
  await page.goto('/')
  // One icon per problem card, and one illustration per persona panel (all panels are in the DOM).
  await expect(page.locator('#problem li > span > svg[aria-hidden="true"]')).toHaveCount(3)
  await expect(page.locator('#who [role=tabpanel] svg[viewBox="0 0 400 260"][aria-hidden="true"]')).toHaveCount(4)
  const exposed = await page.locator('#problem svg, #who svg').evaluateAll(els =>
    els.filter(el => el.closest('[aria-hidden="true"]') === null && el.getAttribute('role') !== 'img').length,
  )
  expect(exposed).toBe(0)
})

test('migration diagram has an accessible name with both CNAME targets', async ({ page }) => {
  await page.goto('/')
  const diagram = page.locator('#migrate').getByRole('img')
  await expect(diagram).toHaveCount(1)
  await expect(diagram).toHaveAccessibleName(/data\.example\.com.*usw\.stape\.io.*eu\.trk\.example\.com/)
})

for (const locale of LOCALES) {
  test(`security region map names every hosting region (${locale})`, async ({ page }) => {
    await page.goto(PATHS[locale])
    const map = page.locator('#security').getByRole('img')
    await expect(map).toHaveCount(1)
    const t = makeT(locale)
    for (const r of REGIONS) await expect(map).toHaveAccessibleName(new RegExp(regionLabel(t, r).replace(/[()]/g, '\\$&')))
  })

  test(`migration diagram names both CNAME targets in order (${locale})`, async ({ page }) => {
    await page.goto(PATHS[locale])
    await expect(page.locator('#migrate').getByRole('img')).toHaveAccessibleName(/data\.example\.com.*usw\.stape\.io.*eu\.trk\.example\.com/)
  })
}
