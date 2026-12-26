import { expect, test } from '@playwright/test'
import { waitForHydration } from './helpers'
import { docsPath } from '../../app/data/docs/steps'
import { SOURCES } from '../../app/data/landing/sources'
import { COMPARE } from '../../app/data/landing/compare'
import { faqItems } from '../../app/data/landing/faq'
import { makeT } from '../messages'

const FAQ = faqItems(makeT('en'))

test('problem section pairs three problems with their fixes, linking to the source, the Meta guide and the plugin section', async ({ page }) => {
  await page.goto('/')
  const cards = page.locator('#problem li')
  await expect(cards).toHaveCount(3)
  await expect(cards.getByTestId('problem-fix')).toHaveCount(3)
  await expect(cards.nth(1)).toContainText('Conversions API')
  await expect(cards.nth(2)).toContainText('only once you confirm the order')
  const hrefs = await page.locator('#problem a').evaluateAll(els => els.map(e => e.getAttribute('href')))
  expect(hrefs).toEqual([SOURCES.easyprivacy.url, docsPath('meta'), '#wordpress'])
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
  await waitForHydration(page)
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
  await expect(page.locator('#compare table tbody tr').nth(3)).not.toContainText('at launch')
  // Trackr's plan and price follow the price list (the live one when the API answers), so only their form is fixed.
  await expect(page.locator('#compare table tbody tr').nth(2).locator('td').first()).toHaveText(/^\s*\S.*, ৳[\d,]+\/mo\s*$/)
})

test('migration has three steps', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#migrate ol > li')).toHaveCount(3)
})

test('plans sizing slider recommends Free at the minimum and a custom plan at the maximum', async ({ page }) => {
  await page.goto('/')
  // Filling before hydration is lost: Vue re-applies v-model's initial value when it mounts.
  await waitForHydration(page)
  const slider = page.getByLabel(/Monthly visitors/)
  const output = page.locator('#plans output')
  await slider.fill('0')
  await expect(output).toContainText('Free')
  await expect(slider).toHaveAttribute('aria-valuetext', '1,000 visitors per month')
  await slider.fill('100')
  await expect(output).toContainText('Custom plan, contact us')
  await expect(page.locator('#plans details')).toContainText('counts as one request')
})

const SECTION_ORDER = ['top', 'proof', 'problem', 'journey', 'how', 'wordpress', 'dns', 'limits', 'tour', 'integrations', 'who', 'compare', 'migrate', 'plans', 'security', 'faq', 'start']

test('sections appear in the agreed order', async ({ page }) => {
  await page.goto('/')
  const ids = await page.locator('main section[id]').evaluateAll(els => els.map(e => e.id))
  expect(ids).toEqual(SECTION_ORDER)
})

test('section heading indexes run 01 to 14 in page order', async ({ page }) => {
  await page.goto('/')
  const indexes = await page.locator('main section:not(#top, #proof, #start) h2').evaluateAll(els =>
    els.map(h => h.parentElement?.querySelector('p.mono > span.text-signal')?.textContent?.trim() ?? ''),
  )
  expect(indexes).toEqual(Array.from({ length: 14 }, (_, i) => String(i + 1).padStart(2, '0')))
})

test('faq has one details per item and opens on click', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#faq details')).toHaveCount(FAQ.length)
  await expect(page.locator('#faq details summary h3')).toHaveCount(FAQ.length)
  const first = page.locator('#faq details').first()
  await first.locator('summary').click()
  await expect(first.locator('p')).toBeVisible()
  await expect(first.locator('p')).toContainText(FAQ[0]!.a.split('.')[0]!)
})

test('faq limit answer uses the limit policy sentence', async ({ page }) => {
  await page.goto('/')
  const item = page.locator('#faq details', { hasText: 'What happens when I reach my limit?' })
  await item.locator('summary').click()
  await expect(item).toContainText('110%')
  await expect(item).not.toContainText('launch')
})

test('hero and final CTA each have a domain form with distinct ids', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('main form')).toHaveCount(2)
  await expect(page.locator('#top-site, #hero-site')).toHaveCount(1)
  await expect(page.locator('#final-site')).toHaveCount(1)
  const dupes = await page.evaluate(() => {
    const seen = new Set<string>()
    const d: string[] = []
    document.querySelectorAll('[id]').forEach((e) => { seen.has(e.id) ? d.push(e.id) : seen.add(e.id) })
    return d
  })
  expect(dupes).toEqual([])
})

test('final CTA links and footer anchors resolve', async ({ page }) => {
  await page.goto('/')
  await expect(page.locator('#start a[href="/login"]')).toHaveText('Sign in')
  await expect(page.locator('#start')).not.toContainText('shop.com')
  const hrefs = await page.locator('footer a[href^="#"]').evaluateAll(els => els.map(e => e.getAttribute('href')!))
  expect(hrefs).toEqual(['#journey', '#tour', '#integrations', '#plans', '#compare', '#migrate', '#security', '#faq', '#top'])
  for (const h of hrefs) await expect(page.locator(h)).toHaveCount(1)
  await expect(page.locator('footer')).not.toContainText('launch')
  await expect(page.locator('footer')).not.toContainText('working name')
})

test('faq Zaraz answer makes no overbroad tag claims', async ({ page }) => {
  await page.goto('/')
  const item = page.locator('#faq details', { hasText: 'Why not Cloudflare Zaraz' })
  await item.locator('summary').click()
  const text = (await item.locator('p').textContent()) ?? ''
  expect(text).toContain('Meta Conversions API tag')
  for (const bad of ['every tag', 'any tag', 'real server-side']) expect(text).not.toContain(bad)
})

test('plan toggles switch currency and billing period, each longer period with its discount', async ({ page }) => {
  await page.goto('/')
  await waitForHydration(page)
  const pro = page.locator('#plans ul > li').nth(1)
  await expect(pro.getByTestId('plan-price')).toHaveText('৳999')
  await expect(page.getByTestId('plan-saving')).toHaveText(['−5%', '−10%', '−17%'])

  await page.getByRole('radio', { name: '3 months' }).click()
  await expect(pro.getByTestId('plan-price')).toHaveText('৳949')
  await expect(pro.getByTestId('plan-price-note')).toHaveText('৳2,847 billed every 3 months')

  await page.getByRole('radio', { name: 'Yearly' }).click()
  await expect(pro.getByTestId('plan-price')).toHaveText('৳829')
  await expect(pro.getByTestId('plan-price-note')).toHaveText('৳9,950 billed yearly')

  await page.getByRole('radio', { name: '$ USD' }).click()
  await expect(pro.getByTestId('plan-price')).toHaveText('$7.50')
  await expect(page.getByRole('radio', { name: '$ USD' })).toHaveAttribute('aria-checked', 'true')
})

test('a paid plan button signs up with the chosen plan, period and currency; Free stays plain', async ({ page }) => {
  await page.goto('/')
  await waitForHydration(page)
  const free = page.locator('#plans ul > li').nth(0).locator('a.btn-primary, a.btn-ghost').last()
  const pro = page.locator('#plans ul > li').nth(1).locator('a.btn-primary, a.btn-ghost').last()
  await expect(free).toHaveAttribute('href', '/register')
  await expect(pro).toHaveAttribute('href', '/register?plan=pro&interval=month&currency=BDT')

  await page.getByRole('radio', { name: 'Yearly' }).click()
  await page.getByRole('radio', { name: '$ USD' }).click()
  await expect(pro).toHaveAttribute('href', '/register?plan=pro&interval=year&currency=USD')
})

test('the register page names the plan picked on the pricing table', async ({ page }) => {
  await page.goto('/register?plan=plus&interval=month&currency=BDT')
  await expect(page.getByText('You chose Plus · ৳1,999/month')).toBeVisible()
  await expect(page.getByText('Free plan, no card.')).toHaveCount(0)

  await page.goto('/register')
  await expect(page.getByText('Free plan, no card.')).toBeVisible()
})

test('the privacy policy says what GEO headers adds and credits the country database', async ({ page }) => {
  await page.goto('/privacy')
  const visitors = page.locator('li', { hasText: "Your visitors' data." })
  await expect(visitors).toContainText("carry the visitor's IP address and browser details")
  await expect(visitors).toContainText("we add the visitor's IP address and approximate location (country)")
  await expect(visitors).toContainText('we do not store the IP address')
  await expect(visitors.getByRole('link', { name: 'IP Geolocation by DB-IP' })).toHaveAttribute('href', 'https://db-ip.com')
})
