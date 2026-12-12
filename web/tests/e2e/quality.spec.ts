import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'
import { collectConsoleErrors, waitForHydration } from './helpers'
import { LOCALES, PATHS } from '../messages'

for (const locale of LOCALES) {
  test(`axe has no serious or critical violations on ${PATHS[locale]}`, async ({ page }) => {
    await page.goto(PATHS[locale])
    await page.waitForLoadState('networkidle')
    const results = await new AxeBuilder({ page })
      .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'])
      .analyze()
    const bad = results.violations.filter(v => v.impact === 'serious' || v.impact === 'critical')
    expect(
      bad.map(v => ({ id: v.id, impact: v.impact, nodes: v.nodes.map(n => n.target.join(' ')).slice(0, 6) })),
    ).toEqual([])
  })

  test(`no horizontal overflow at 320px on ${PATHS[locale]}`, async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 700 })
    await page.goto(PATHS[locale])
    await page.waitForLoadState('networkidle')
    const width = await page.evaluate(() => document.documentElement.scrollWidth)
    expect(width).toBeLessThanOrEqual(320)
  })
}

test('keyboard reaches both domain forms and every tab list', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'desktop', 'tab order is the same in every project')
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  const targets = ['#hero-site', '#dns [role=tab][tabindex="0"]', '#tour [role=tab][tabindex="0"]', '#who [role=tab][tabindex="0"]', '#final-site']
  const reached = new Set<string>()
  for (let i = 0; i < 250 && reached.size < targets.length; i++) {
    await page.keyboard.press('Tab')
    for (const sel of targets) {
      if (await page.locator(sel).first().evaluate(el => el === document.activeElement)) reached.add(sel)
    }
  }
  expect([...reached].sort()).toEqual([...targets].sort())
})

test('no-webgl project starts the scene, hits the unavailable path, keeps the SVG and logs no errors', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'no-webgl', 'only meaningful without WebGL')
  const errors = collectConsoleErrors(page)
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await expect(page.locator('#top [data-scene]')).toHaveAttribute('data-scene', 'pending')
  // Interacting starts the scene: the three.js chunk loads and the WebGL probe fails.
  await page.mouse.move(200, 200)
  await page.mouse.move(400, 300)
  await expect(page.locator('#top [data-scene]')).toHaveAttribute('data-scene', 'fallback')
  await expect(page.locator('#top canvas')).toHaveCount(0)
  await expect(page.locator('#top svg.signal-fallback')).toBeVisible()
  await expect(page.locator('#top svg.signal-fallback').locator('xpath=..')).not.toHaveClass(/opacity-0/)
  expect(errors).toEqual([])
})

test('desktop: the WebGL canvas appears in the hero after the first interaction', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'desktop', 'needs WebGL and normal motion')
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await expect(page.locator('#top canvas')).toHaveCount(0)
  await page.mouse.move(300, 300)
  await page.mouse.move(500, 350)
  await expect(page.locator('#top [data-scene]')).toHaveAttribute('data-scene', 'live', { timeout: 15_000 })
  await expect(page.locator('#top canvas')).toBeVisible()
})

test('reduced-motion: the scene never starts, even after interaction', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'reduced-motion', 'only meaningful with reduced motion')
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await page.mouse.move(300, 300)
  await page.mouse.move(500, 350)
  await page.mouse.wheel(0, 400)
  // Poll past the 3.5 s idle start: the scene must never go live.
  const states = new Set<string>()
  for (let i = 0; i < 25; i++) {
    states.add((await page.locator('#top [data-scene]').getAttribute('data-scene')) ?? '')
    await page.waitForTimeout(200)
  }
  expect([...states]).toEqual(['pending'])
  await expect(page.getByRole('button', { name: 'Pause animation' })).toHaveCount(0)
  await expect(page.locator('#top canvas')).toHaveCount(0)
  await expect(page.locator('#top svg.signal-fallback')).toBeVisible()
})

test('reduced-motion: no running CSS animations', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'reduced-motion', 'only meaningful with reduced motion')
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  const running = await page.evaluate(() =>
    document.getAnimations()
      .filter(a => a.playState === 'running')
      .map(a => `${(a as CSSAnimation).animationName ?? a.id ?? 'anim'} on ${(a.effect as KeyframeEffect | null)?.target?.tagName}`),
  )
  expect(running).toEqual([])
})

test('three.js is not in the entry chunk', async ({ page, request }) => {
  const html = await (await request.get('/')).text()
  const srcs = new Set<string>()
  for (const m of html.matchAll(/<(?:link[^>]+rel="modulepreload"[^>]+href|script[^>]+src)="([^"]+)"/g)) srcs.add(m[1]!)
  for (const m of html.matchAll(/<link[^>]+href="([^"]+)"[^>]+rel="modulepreload"/g)) srcs.add(m[1]!)
  expect(srcs.size).toBeGreaterThan(0)
  let body = ''
  for (const s of srcs) body += await (await request.get(s)).text()
  expect(body).not.toContain('WebGLRenderer')
})

test('desktop: the scene also starts on its own after load, without interaction', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'desktop', 'needs WebGL and normal motion')
  await page.goto('/')
  await expect(page.locator('#top [data-scene]')).toHaveAttribute('data-scene', 'live', { timeout: 20_000 })
})

const heroAnimations = (page: import('@playwright/test').Page) =>
  page.evaluate(() =>
    document.querySelector('#top')!.getAnimations({ subtree: true }).map(a => a.playState),
  )

test('pause animation: stops the SVG animations, the ping and the canvas, and is remembered', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name === 'reduced-motion', 'reduced motion is already paused and has no toggle')
  await page.goto('/')
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  const button = page.getByRole('button', { name: 'Pause animation' })
  await expect(button).toHaveAttribute('aria-pressed', 'false')
  if (testInfo.project.name === 'desktop') {
    await expect(page.locator('#top [data-scene]')).toHaveAttribute('data-scene', 'live', { timeout: 20_000 })
    await expect(page.locator('#top canvas')).toBeVisible()
  }
  await button.focus()
  await page.keyboard.press('Enter')
  await expect(button).toHaveAttribute('aria-pressed', 'true')
  await expect(page.locator('#top canvas')).toHaveCount(0)
  await expect(page.locator('#top [data-scene]')).toHaveAttribute('data-scene', 'pending')
  expect((await heroAnimations(page)).length).toBeGreaterThan(0) // the paused SVG animations still exist
  // Poll: the fade back to the SVG is a 0.7 s transition, which finishes on its own.
  await expect.poll(async () => (await heroAnimations(page)).filter(s => s !== 'paused')).toEqual([])
  expect(await page.evaluate(() => localStorage.getItem('trackr:motion'))).toBe('paused')

  // The choice survives a reload, and the scene stays off.
  await page.reload()
  await page.waitForLoadState('networkidle')
  await waitForHydration(page)
  await expect(page.getByRole('button', { name: 'Pause animation' })).toHaveAttribute('aria-pressed', 'true')
  await page.mouse.move(300, 300)
  await page.mouse.move(500, 350)
  await page.waitForTimeout(4500)
  await expect(page.locator('#top canvas')).toHaveCount(0)
  expect((await heroAnimations(page)).filter(s => s !== 'paused')).toEqual([])
})
