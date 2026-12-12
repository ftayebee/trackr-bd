// Captures the dashboard screenshots used by the landing page tour.
// Needs the API and web app running against data from MarketingDemoSeeder. Run the API with
// PLATFORM_PROVISIONER=simulated and TRACKING_BASE_DOMAIN=trk.example.com (built-in hostnames are
// stored when the seeder runs, so set it before seeding), so every host in the images is reserved:
//   WEB_URL=http://localhost:3711 npx tsx scripts/capture-screens.ts
// Set ONLY=container,team to capture a subset, and SCREENS_DIR to write somewhere other than public/screens.
import { chromium } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const WEB_URL = process.env.WEB_URL ?? 'http://localhost:3000'
// Local test values seeded by MarketingDemoSeeder (see README.md).
const EMAIL = process.env.DEMO_EMAIL ?? 'marketing@trackr.test'
const PASSWORD = process.env.DEMO_PASSWORD ?? 'password'
const ONLY = process.env.ONLY ? new Set(process.env.ONLY.split(',').map(s => s.trim())) : null
const OUT = process.env.SCREENS_DIR ?? join(dirname(fileURLToPath(import.meta.url)), '..', 'public', 'screens')

mkdirSync(OUT, { recursive: true })

const browser = await chromium.launch()
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 })
const page = await context.newPage()

async function shoot(name: string, ready: () => Promise<unknown>) {
  if (ONLY && !ONLY.has(name)) return
  await ready()
  await page.waitForLoadState('networkidle')
  // Hide dev-only chrome: the Nuxt devtools badge and the local-environment notice.
  await page.addStyleTag({ content: '#nuxt-devtools-anchor, nuxt-devtools-frame, devframes-onboard { display: none !important }' })
  await page.evaluate(() => {
    document.querySelectorAll('div').forEach((el) => {
      if (/Development environment\.|Real runtime: Docker/.test(el.textContent ?? '') && el.querySelectorAll('div').length < 3) el.remove()
    })
  })
  await page.waitForTimeout(400)
  await page.screenshot({ path: join(OUT, `${name}.png`) })
  console.log(`captured ${name}.png`)
}

try {
  await page.goto(`${WEB_URL}/login`)
  await page.getByLabel('Email').fill(EMAIL)
  await page.getByLabel('Password').fill(PASSWORD)
  await page.getByRole('button', { name: /sign in|log in/i }).click()
  await page.waitForURL('**/app**')

  await shoot('containers', async () => {
    await page.goto(`${WEB_URL}/app`)
    await page.getByText('Example Store (web)').first().waitFor()
  })

  await shoot('domains', async () => {
    await page.goto(`${WEB_URL}/app`)
    // The landing container shows the proxied_detected domain with its DNS fix.
    await page.locator('a[href^="/app/containers/"]', { hasText: 'Example Store (landing)' }).click()
    await page.getByText('track.example.org').first().waitFor()
  })

  await shoot('container', async () => {
    await page.goto(`${WEB_URL}/app`)
    // The web container has finished setup: config, an active custom domain and its built-in URL.
    await page.locator('a[href^="/app/containers/"]', { hasText: 'Example Store (web)' }).click()
    await page.getByText('data.example.com').first().waitFor()
  })

  await shoot('team', async () => {
    await page.goto(`${WEB_URL}/app/team`)
    await page.getByText('lena@example.com').first().waitFor()
  })

  await shoot('activity', async () => {
    await page.goto(`${WEB_URL}/app/activity`)
    await page.getByText('created the workspace').first().waitFor()
  })
} finally {
  await browser.close()
}
