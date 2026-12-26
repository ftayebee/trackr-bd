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
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, colorScheme: 'dark' })
const page = await context.newPage()

async function shoot(name: string, ready: () => Promise<unknown>) {
  if (ONLY && !ONLY.has(name)) return
  await ready()
  await page.waitForLoadState('networkidle')
  await page.waitForFunction(() => !document.querySelector('.skeleton'))
  // Hide dev-only chrome: the Nuxt devtools badge and the local-environment notice.
  await page.addStyleTag({ content: '#nuxt-devtools-anchor, nuxt-devtools-frame, devframes-onboard, #nuxt-devtools-container, vite-error-overlay, nuxt-error-overlay, nuxt-error-overlay-badge { display: none !important }' })
  await page.evaluate(() => {
    document.querySelectorAll('div').forEach((el) => {
      if (/Development environment\.|Real runtime: Docker/.test(el.textContent ?? '') && el.querySelectorAll('div').length < 3) el.remove()
    })
  })
  // Local-only dashboard parts: the DNS simulator, the gateway's local port on example domains, and
  // hostnames seeded under *.localhost (shown as the reserved example domain the site uses).
  await page.evaluate(() => {
    document.querySelectorAll('p.label').forEach((el) => {
      if (el.textContent?.includes('Simulate DNS')) el.parentElement?.remove()
    })
    const text = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
    while (text.nextNode()) {
      const node = text.currentNode
      const before = node.nodeValue ?? ''
      const after = before.replaceAll('trk.localhost', 'trk.example.com').replace(/(\.example\.(?:com|org)):\d+/g, '$1')
      if (after !== before) node.nodeValue = after
    }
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

  // /app is two pictures: its top with the usage charts, and further down with the container list.
  const openMain = async () => {
    await page.goto(`${WEB_URL}/app`)
    await page.getByTestId('row-requests').first().waitFor()
    await page.locator('[data-testid="chart-requests"] svg[role="img"]').waitFor()
  }

  // Taller than the others, so all four charts are whole. Tour.vue gives this picture the same height.
  await shoot('dashboard', async () => {
    await page.setViewportSize({ width: 1440, height: 1118 })
    await openMain()
  })
  await page.setViewportSize({ width: 1440, height: 900 })

  await shoot('containers', async () => {
    await openMain()
    await page.waitForLoadState('networkidle')
    // Start at the events and purchases row, under the header. The page ends too soon to scroll that far,
    // so it gets some room below the table first.
    await page.addStyleTag({ content: 'main { padding-bottom: 320px !important }' })
    await page.getByTestId('chart-events').evaluate((card) => {
      const header = document.querySelector('header')!.getBoundingClientRect().bottom
      window.scrollTo({ top: window.scrollY + card.getBoundingClientRect().top - header - 12, behavior: 'instant' })
    })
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
