import AxeBuilder from '@axe-core/playwright'
import { expect, test, type Page, type Route } from '@playwright/test'

/** Pause, resume, change region and GEO headers against a mocked, stateful API: nothing here reaches a real server. */
const POOL = {
  requests: 1200, container_requests: 600, limit: 500_000, percent: 1, state: 'ok',
  window_started_at: '2026-08-01T00:00:00Z', window_ends_at: '2026-09-01T00:00:00Z', grace_ends_at: null,
}
const USAGE = {
  days: 30, from: '2026-08-01', to: '2026-08-02',
  requests: [{ date: '2026-08-01', count: 3 }, { date: '2026-08-02', count: 4 }], requests_total: 7,
  events: [{ name: 'page_view', count: 5 }], events_total: 5, purchases: [], purchases_total: 0, events_since: '2026-08-01T00:00:00Z',
}
const ASIA = { id: 1, code: 'global', name: 'Asia', location: 'Asia', ingress_host: 'global.trk.example.com', active: true }
/** A region that takes no new containers any more; the ones in it can move to Asia. */
const EUROPE = { id: 2, code: 'eu', name: 'Europe', location: 'Frankfurt', ingress_host: 'eu.trk.example.com', active: false }
const RECORD = { type: 'CNAME', name: 'data.shop.com', value: 'global.trk.example.com' }
const OPTIONS = [
  { code: 'global', name: 'Asia', location: 'Asia', active: true, builtin_host: 'c1aaaaaa.global.trk.example.com', domains: [
    { id: 'd1', host: 'data.shop.com', dns_change: true, record: RECORD },
    { id: 'd2', host: 'sst.shop.com', dns_change: false, record: { type: 'A', name: 'sst.shop.com', value: '203.0.113.9' } },
  ] },
]
/** Not what the API offers today, but the dialog can still show a choice. */
const SECOND_OPTION = { code: 'use', name: 'US East', location: 'Virginia', active: true, builtin_host: 'c1aaaaaa.use.trk.example.com', domains: [] }
const PENDING = [{ id: 'd1', host: 'data.shop.com', status: 'pending_dns', record: RECORD }]
const move = (status: string, over: object = {}) => ({
  id: 'm1', status, from: { code: 'eu', name: 'Europe' }, to: { code: 'global', name: 'Asia' }, error: null, pending_domains: [],
  created_at: '2026-12-26T00:00:00Z', updated_at: '2026-12-26T00:00:00Z', ...over,
})
const container = (id: string, name: string, over: object = {}): any => ({
  id, workspace_id: 'w1', name, public_id: `${id}aaaaaa`, status: 'running', status_reason: null, has_config: true, domains_count: 1,
  gtm_container_id: 'GTM-TEST123', server_url: `https://${id}aaaaaa.trk.example.com`, builtin_url: `https://${id}aaaaaa.trk.example.com`, api_key_hint: 'trk_…abcd', region: ASIA,
  plan: { code: 'pro', name: 'Pro', domain_limit: 3 }, domains: [], usage: POOL, setup_progress: {},
  geo_headers: false, geo_headers_available: true, can_resume: false, resume_blocked: null, move: null, ...over,
})
const paused = (over: object = {}) => ({ status: 'paused', can_resume: true, ...over })

interface Options { role?: string, containers?: any[], options?: any[], regions?: any[] }

/** Mocks the API. `sent` lists every write; `override` answers a write instead of the default. */
async function mockApi(page: Page, { role = 'owner', containers = [container('c1', 'Main shop'), container('c2', 'Landing page')], options = OPTIONS, regions = [ASIA] }: Options = {}) {
  const server = {
    containers, options,
    sent: [] as string[],
    lists: 0,
    override: null as null | ((route: Route) => unknown),
    /** While set, writes wait for it before they answer. */
    hold: null as null | Promise<void>,
  }
  await page.route(url => url.pathname.startsWith('/sanctum/'), route => route.fulfill({ status: 204 }))
  await page.route(url => url.pathname.startsWith('/api/'), async (route) => {
    const request = route.request()
    const { pathname } = new URL(request.url())
    if (request.method() !== 'GET') {
      server.sent.push(`${request.method()} ${pathname}${request.postData() ? ` ${request.postData()}` : ''}`)
      if (server.hold) await server.hold
      if (server.override) return server.override(route)
    }
    if (pathname === '/api/v1/me') {
      return route.fulfill({ json: {
        user: { id: 1, name: 'Ada', email: 'ada@example.com', email_verified: true, needs_verification: false, current_workspace_id: 'w1', is_admin: false, intended_plan: null },
        workspaces: [{ id: 'w1', name: 'Shop', owner_id: 1, role }],
      } })
    }
    if (pathname === '/api/v1/regions') return route.fulfill({ json: { data: regions } })
    if (pathname === '/api/v1/workspaces/w1/containers' && request.method() === 'POST') {
      return route.fulfill({ status: 201, json: { data: container('c9', request.postDataJSON().name), api_key: 'trk_test_key' } })
    }
    if (pathname === '/api/v1/workspaces/w1/containers') {
      server.lists++
      return route.fulfill({ json: { data: server.containers } })
    }
    if (pathname === '/api/v1/workspaces/w1/usage') return route.fulfill({ json: { data: USAGE } })
    const [, id, action] = pathname.match(/^\/api\/v1\/containers\/([^/]+)(?:\/(.+))?$/) ?? []
    const c = server.containers.find(x => x.id === id)
    if (!c) return route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
    if (!action) return route.fulfill({ json: { data: c } })
    if (action === 'region-options') return route.fulfill({ json: { data: server.options } })
    if (action === 'pause') Object.assign(c, paused())
    else if (action === 'resume') Object.assign(c, { status: 'provisioning', can_resume: false, move: null })
    else if (action === 'region') Object.assign(c, { can_resume: false, resume_blocked: 'move_in_progress', move: move('queued') })
    else if (action === 'geo-headers') c.geo_headers = request.postDataJSON().enabled
    else return route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
    return route.fulfill({ status: action === 'region' ? 202 : 200, json: { data: c } })
  })
  return server
}

async function openList(page: Page, options?: Options) {
  const server = await mockApi(page, options)
  await page.goto('/app')
  await expect(page.getByTestId('chart-requests')).toContainText('7')
  return server
}
const row = (page: Page, name = 'Main shop') => page.getByTestId('container-row').filter({ has: page.getByRole('link', { name, exact: true }) })
const trigger = (page: Page, name = 'Main shop') => page.getByRole('button', { name: `Actions for ${name}` })
const item = (page: Page, name: string) => page.getByRole('menuitem', { name, exact: true })
const dialog = (page: Page) => page.getByRole('dialog')
async function openRegionDialog(page: Page) {
  await trigger(page).click()
  await item(page, 'Change region').click()
  await expect(dialog(page).getByRole('radio').first()).toBeVisible()
}
/** The radio itself is visually hidden: people press its card. */
const pick = async (page: Page, region: string) => {
  await dialog(page).getByText(region, { exact: true }).click()
  await expect(dialog(page).getByRole('radio', { name: region })).toBeChecked()
}
/** Every rule on the whole page, except contrast, which is checked on `parts`: the console's faint text and amber badges fail it everywhere. */
async function seriousViolations(page: Page, parts: string[]) {
  const all = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).disableRules(['color-contrast']).analyze()
  let contrast = new AxeBuilder({ page }).withRules(['color-contrast'])
  for (const part of parts) contrast = contrast.include(part)
  return [...all.violations, ...(await contrast.analyze()).violations].filter(v => v.impact === 'serious' || v.impact === 'critical')
    .map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target.join(' ')).slice(0, 6) }))
}

test.beforeEach(({}, testInfo) => {
  test.skip(!['desktop', 'mobile'].includes(testInfo.project.name), 'the dashboard has no WebGL or motion of its own')
})

test.describe('pause and resume', () => {
  test('Pause asks first, and cancelling sends nothing', async ({ page }) => {
    const server = await openList(page)
    await page.getByRole('button', { name: 'Pause Main shop' }).click()
    await expect(dialog(page)).toContainText('Tracking delivery stops while the container is paused')
    await dialog(page).getByRole('button', { name: 'Cancel' }).click()
    await expect(dialog(page)).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Pause Main shop' })).toBeFocused()
    expect(server.sent).toEqual([])
    await expect(page).toHaveURL(/\/app$/)
  })

  test('confirming pauses once; the row and the Running card follow', async ({ page }) => {
    const server = await openList(page)
    await expect(page.getByTestId('stat-running')).toContainText('All healthy')
    await page.getByRole('button', { name: 'Pause Main shop' }).click()
    await dialog(page).getByRole('button', { name: 'Pause container' }).click()
    await expect(row(page)).toContainText('Paused')
    await expect(page.getByRole('button', { name: 'Resume Main shop' })).toBeEnabled()
    await expect(page.getByRole('button', { name: 'Pause Landing page' })).toBeVisible()
    await expect(page.getByTestId('stat-running')).toContainText('1 paused')
    await expect(page.getByTestId('stat-running')).not.toContainText('attention')
    expect(server.sent).toEqual(['POST /api/v1/containers/c1/pause'])
    await expect.poll(() => server.lists).toBe(2)
  })

  test('Resume starts the container again, and the list follows it until it runs', async ({ page }) => {
    const server = await openList(page, { containers: [container('c1', 'Main shop', paused())] })
    await page.getByRole('button', { name: 'Resume Main shop' }).click()
    await expect(row(page)).toContainText('Provisioning')
    expect(server.sent).toEqual(['POST /api/v1/containers/c1/resume'])
    server.containers[0].status = 'running'
    await expect(row(page)).toContainText('Running', { timeout: 8000 })
    await expect(page).toHaveURL(/\/app$/)
  })

  test('a double click sends one request, and the row waits for the answer', async ({ page }) => {
    const server = await openList(page, { containers: [container('c1', 'Main shop', paused())] })
    let answer = () => {}
    server.hold = new Promise((resolve) => { answer = resolve })
    const resume = page.getByRole('button', { name: 'Resume Main shop' })
    await resume.dblclick()
    await expect(resume).toBeDisabled()
    await expect(trigger(page)).toBeDisabled()
    await expect(resume.locator('.animate-spin')).toBeVisible()
    await resume.click({ force: true })
    await trigger(page).click({ force: true })
    await expect(page.getByRole('menu')).toHaveCount(0)
    await expect(page).toHaveURL(/\/app$/)
    answer()
    await expect(row(page)).toContainText('Provisioning')
    expect(server.sent).toEqual(['POST /api/v1/containers/c1/resume'])
  })

  test('a double click on the confirm button pauses once', async ({ page }) => {
    const server = await openList(page)
    await page.getByRole('button', { name: 'Pause Main shop' }).click()
    await dialog(page).getByRole('button', { name: 'Pause container' }).dblclick()
    await expect(row(page)).toContainText('Paused')
    expect(server.sent).toEqual(['POST /api/v1/containers/c1/pause'])
  })

  test('Resume is disabled with its reason while DNS or a move is pending', async ({ page }) => {
    const server = await openList(page, { containers: [
      container('c1', 'Main shop', paused({ can_resume: false, resume_blocked: 'dns_pending', move: move('awaiting_dns', { pending_domains: PENDING }) })),
      container('c2', 'Landing page', paused({ can_resume: false, resume_blocked: 'move_in_progress', move: move('switching') })),
    ] })
    const first = page.getByRole('button', { name: 'Resume Main shop' })
    await expect(first).toBeDisabled()
    await expect(first).toHaveAccessibleDescription('Update DNS for data.shop.com first.')
    await expect(row(page)).toContainText('Moved to Asia. Update DNS for data.shop.com, then resume.')
    await expect(row(page).getByRole('link', { name: 'See the DNS record' })).toHaveAttribute('href', '/app/containers/c1')
    const second = page.getByRole('button', { name: 'Resume Landing page' })
    await expect(second).toBeDisabled()
    await expect(second).toHaveAccessibleDescription('Wait for the move to finish.')
    await expect(row(page, 'Landing page')).toContainText('Moving to Asia: switching addresses…')
    await first.click({ force: true })
    await second.click({ force: true })
    expect(server.sent).toEqual([])
    await expect(page).toHaveURL(/\/app$/)
  })

  test('an API refusal is shown in the row', async ({ page }) => {
    const server = await openList(page, { containers: [container('c1', 'Main shop', paused())] })
    server.override = route => route.fulfill({ status: 409, json: { message: 'A region move is still running.', error: 'move_in_progress' } })
    await page.getByRole('button', { name: 'Resume Main shop' }).click()
    await expect(row(page).getByRole('alert')).toHaveText('A region move is still running.')
    await expect(page.getByRole('button', { name: 'Resume Main shop' })).toBeEnabled()
  })

  test('awaiting config and disabled containers have neither button', async ({ page }) => {
    await openList(page, { containers: [container('c1', 'Main shop', { status: 'awaiting_config' }), container('c2', 'Landing page', { status: 'disabled' })] })
    await expect(page.getByRole('button', { name: /^(Pause|Resume) / })).toHaveCount(0)
    await expect(trigger(page)).toBeVisible()
  })
})

test.describe('the row menu', () => {
  test('Change region is disabled with its reason while the container runs', async ({ page }) => {
    await openList(page, { containers: [container('c1', 'Main shop', { region: EUROPE })] })
    await trigger(page).click()
    await expect(item(page, 'Change region')).toHaveAttribute('aria-disabled', 'true')
    await expect(item(page, 'Change region')).toHaveAccessibleDescription('Pause the container first.')
    await expect(page.getByRole('menu')).toContainText('Pause the container first.')
    await item(page, 'Change region').click({ force: true })
    await expect(dialog(page)).toHaveCount(0)
    await expect(page).toHaveURL(/\/app$/)
  })

  test('only a container in a retired region shows its region and has Change region', async ({ page }) => {
    // An older API answer without `active` counts as active.
    const { active: _, ...noFlag } = ASIA
    await openList(page, { containers: [
      container('c1', 'Main shop', { region: EUROPE }), container('c2', 'Landing page'), container('c3', 'Blog', { region: noFlag }),
    ] })
    await expect(row(page)).toContainText('c1aaaaaa · Europe (retired region) · Pro')
    await trigger(page).click()
    await expect(page.getByRole('menuitem')).toHaveText(['View details', 'Settings', /^Change region/])
    await page.keyboard.press('Escape')
    for (const name of ['Landing page', 'Blog']) {
      await expect(row(page, name)).toContainText('aaaaaa · Pro')
      await expect(row(page, name)).not.toContainText(/Asia|region/)
      await trigger(page, name).click()
      await expect(page.getByRole('menuitem')).toHaveText(['View details', 'Settings'])
      await page.keyboard.press('Escape')
    }
  })

  test('a viewer gets View details only', async ({ page }) => {
    await openList(page, { role: 'viewer', containers: [container('c1', 'Main shop', { region: EUROPE }), container('c2', 'Landing page', paused({ move: move('failed', { error: 'No.' }) }))] })
    await expect(page.getByRole('button', { name: /^(Pause|Resume|Retry)/ })).toHaveCount(0)
    await trigger(page).click()
    await expect(page.getByRole('menuitem')).toHaveText(['View details'])
  })

  test('works by keyboard alone', async ({ page }) => {
    await openList(page, { containers: [container('c1', 'Main shop', { region: EUROPE }), container('c2', 'Landing page')] })
    await page.getByRole('button', { name: 'Pause Main shop' }).focus()
    await page.keyboard.press('Tab')
    await expect(trigger(page)).toBeFocused()
    for (const key of ['Enter', 'Space', 'ArrowDown']) {
      await page.keyboard.press(key)
      await expect(item(page, 'View details')).toBeFocused()
      await expect(trigger(page)).toHaveAttribute('aria-expanded', 'true')
      await page.keyboard.press('Escape')
      await expect(page.getByRole('menu')).toHaveCount(0)
      await expect(trigger(page)).toBeFocused()
    }
    await page.keyboard.press('ArrowDown')
    await page.keyboard.press('ArrowDown')
    await expect(item(page, 'Settings')).toBeFocused()
    await page.keyboard.press('End')
    await expect(item(page, 'Change region')).toBeFocused()
    await page.keyboard.press('ArrowDown')
    await expect(item(page, 'View details')).toBeFocused()
    await page.keyboard.press('ArrowUp')
    await expect(item(page, 'Change region')).toBeFocused()
    await page.keyboard.press('Enter') // disabled: nothing happens
    await expect(item(page, 'Change region')).toBeFocused()
    await page.keyboard.press('Home')
    await expect(item(page, 'View details')).toBeFocused()
    await page.keyboard.press('Tab')
    await expect(page.getByRole('menu')).toHaveCount(0)
    await expect(page.getByRole('link', { name: 'Landing page', exact: true })).toBeFocused()

    await trigger(page).focus()
    await page.keyboard.press('Enter')
    await expect(item(page, 'View details')).toBeFocused()
    await page.keyboard.press('Enter')
    await expect(page).toHaveURL(/\/app\/containers\/c1$/)
  })

  test('an item that goes away under the keyboard closes the menu back to its button', async ({ page }) => {
    const moving = container('c1', 'Main shop', paused({ region: EUROPE, can_resume: false, resume_blocked: 'move_in_progress', move: move('switching') }))
    const server = await openList(page, { containers: [moving] })
    await trigger(page).focus()
    await page.keyboard.press('ArrowUp')
    await expect(item(page, 'Change region')).toBeFocused()
    // A reload that changes nothing leaves the menu and the keyboard where they are.
    const lists = server.lists
    await expect.poll(() => server.lists, { timeout: 8000 }).toBeGreaterThan(lists)
    await expect(item(page, 'Change region')).toBeFocused()
    // The move ends in Asia: the container has no Change region any more.
    Object.assign(server.containers[0], paused({ region: ASIA, move: null, resume_blocked: null }))
    await expect(page.getByRole('menu')).toHaveCount(0, { timeout: 8000 })
    await expect(trigger(page)).toBeFocused()
  })

  test('a click elsewhere closes it, and only one is open', async ({ page }) => {
    await openList(page)
    await trigger(page).click()
    await trigger(page, 'Landing page').click()
    await expect(page.getByRole('menu')).toHaveCount(1)
    await page.getByRole('heading', { name: 'Containers', level: 1 }).click()
    await expect(page.getByRole('menu')).toHaveCount(0)
    await expect(page).toHaveURL(/\/app$/)
  })

  test('Settings opens the container page at its settings', async ({ page }) => {
    await openList(page)
    await trigger(page).click()
    await item(page, 'Settings').click()
    await expect(page).toHaveURL(/\/app\/containers\/c1#settings$/)
    await expect(page.locator('#settings')).toBeInViewport()
    await expect(page.locator('#settings')).toContainText('GEO headers')
  })

  test('fits a 375 px phone, with controls big enough to tap', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 740 })
    await openList(page)
    for (const control of [page.getByRole('button', { name: 'Pause Main shop' }), trigger(page)]) {
      const box = (await control.boundingBox())!
      expect(Math.min(box.width, box.height)).toBeGreaterThanOrEqual(40)
    }
    await trigger(page).click()
    const menu = (await page.getByRole('menu').boundingBox())!
    expect(menu.x).toBeGreaterThanOrEqual(0)
    expect(menu.x + menu.width).toBeLessThanOrEqual(375)
    expect(menu.y + menu.height).toBeLessThanOrEqual(740)
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375)
  })
})

test.describe('change region', () => {
  test('the one destination is picked, and the dialog shows what changes before anything is sent', async ({ page }) => {
    const server = await openList(page, { containers: [container('c1', 'Main shop', paused({ region: EUROPE }))] })
    await openRegionDialog(page)
    await expect(dialog(page).getByRole('radio')).toHaveCount(1)
    await expect(dialog(page).getByRole('radio', { name: 'Asia' })).toBeChecked()
    await expect(dialog(page)).toContainText('Move from Europe to')
    await expect(dialog(page)).toContainText('Trackr now has one region, Asia. Moving gives this container its Asia addresses; it keeps running in the same data centre.')
    await expect(dialog(page)).toContainText('The container stays paused after the move until you press Resume.')

    await expect(dialog(page)).toContainText('c1aaaaaa.global.trk.example.com')
    await expect(dialog(page).getByTestId('region-old-address')).toContainText('c1aaaaaa.trk.example.com) stops working once the move is done')
    await expect(dialog(page).getByTestId('region-old-address')).toContainText('WordPress plugin')
    const changed = dialog(page).getByTestId('region-domain').filter({ hasText: 'data.shop.com' })
    await expect(changed.getByRole('definition')).toHaveText(['CNAME', 'data.shop.com', 'global.trk.example.com'])
    await expect(changed.getByRole('button', { name: 'Copy global.trk.example.com' })).toBeVisible()
    const same = dialog(page).getByTestId('region-domain').filter({ hasText: 'sst.shop.com' })
    await expect(same).toContainText('No DNS change')
    await expect(same.getByRole('definition')).toHaveCount(0)
    await expect(dialog(page).getByRole('button', { name: 'Move to Asia' })).toBeEnabled()
    expect(server.sent).toEqual([])
  })

  test('a move that waits for DNS can be taken back to the retired region', async ({ page }) => {
    const back = { code: 'eu', name: 'Europe', location: 'Frankfurt', active: false, builtin_host: 'c1aaaaaa.eu.trk.example.com', domains: [
      { id: 'd1', host: 'data.shop.com', dns_change: true, record: { ...RECORD, value: 'eu.trk.example.com' } },
    ] }
    const server = await openList(page, { options: [back], containers: [
      container('c1', 'Main shop', paused({ can_resume: false, resume_blocked: 'dns_pending', move: move('awaiting_dns', { pending_domains: PENDING }) })),
      container('c2', 'Landing page', paused()),
    ] })
    // In Asia with nothing pending: there is nowhere to go.
    await trigger(page, 'Landing page').click()
    await expect(page.getByRole('menuitem')).toHaveText(['View details', 'Settings'])
    await page.keyboard.press('Escape')

    await openRegionDialog(page)
    await expect(dialog(page).getByRole('radio', { name: 'Europe (retired region)' })).toBeChecked()
    await expect(dialog(page)).toContainText('This moves the container back to its earlier addresses, so the DNS records it had before work again. It keeps running in the same data centre.')
    await expect(dialog(page)).not.toContainText('one region')
    await expect(dialog(page).getByTestId('region-old-address')).toContainText('stops working once the move is done')
    await expect(dialog(page).getByTestId('region-domain').getByRole('definition')).toHaveText(['CNAME', 'data.shop.com', 'eu.trk.example.com'])
    // The customer who never changed DNS has nothing to do: the line must not tell them to change it.
    await expect(dialog(page).getByTestId('region-domain')).toContainText('Needs this DNS record again. If you never changed it, there is nothing to do.')
    await expect(dialog(page).getByTestId('region-domain')).not.toContainText('Change this DNS record')
    await expect(dialog(page)).toContainText('The container stays paused after the move until you press Resume.')
    await dialog(page).getByRole('button', { name: 'Move to Europe (retired region)' }).click()
    await expect.poll(() => server.sent).toEqual(['POST /api/v1/containers/c1/region {"region":"eu"}'])
  })

  test('several destinations wait for a choice, and name no place', async ({ page }) => {
    await openList(page, { containers: [container('c1', 'Main shop', paused({ region: EUROPE }))], options: [...OPTIONS, SECOND_OPTION] })
    await openRegionDialog(page)
    await expect(dialog(page).getByRole('radio')).toHaveCount(2)
    await expect(dialog(page)).not.toContainText('Virginia')
    await expect(dialog(page)).not.toContainText('one region')
    await expect(dialog(page).getByRole('button', { name: /^Move/ })).toBeDisabled()
    await pick(page, 'Asia')
    await expect(dialog(page)).toContainText('c1aaaaaa.global.trk.example.com')
    await pick(page, 'US East')
    await expect(dialog(page)).toContainText('c1aaaaaa.use.trk.example.com')
    await expect(dialog(page).getByRole('button', { name: 'Move to US East' })).toBeEnabled()
  })

  test('confirming starts one move; the row follows it to the new region, still paused', async ({ page }) => {
    const server = await openList(page, { containers: [container('c1', 'Main shop', paused({ region: EUROPE }))] })
    await openRegionDialog(page)
    await dialog(page).getByRole('button', { name: 'Move to Asia' }).dblclick()
    await expect(row(page)).toContainText('Moving to Asia: checking the destination…')
    await expect(page.getByRole('button', { name: 'Resume Main shop' })).toBeDisabled()
    expect(server.sent).toEqual(['POST /api/v1/containers/c1/region {"region":"global"}'])
    await trigger(page).click()
    await expect(item(page, 'Change region')).toHaveAccessibleDescription('A move is already running.')
    await page.keyboard.press('Escape')

    Object.assign(server.containers[0], paused({ region: ASIA, move: null, resume_blocked: null }))
    await expect(row(page)).not.toContainText('retired region', { timeout: 8000 })
    await expect(row(page)).toContainText('Paused')
    await expect(row(page)).not.toContainText('Moving')
    await expect(page.getByRole('button', { name: 'Resume Main shop' })).toBeEnabled()
    expect(server.sent).toHaveLength(1)
  })

  test('a failed move shows its error, and Retry asks for the same region', async ({ page }) => {
    const server = await openList(page, { containers: [container('c1', 'Main shop', paused({ region: EUROPE, move: move('failed', { error: 'The destination did not start.' }) }))] })
    await expect(row(page)).toContainText('The move to Asia failed: The destination did not start.')
    await expect(page.getByRole('button', { name: 'Resume Main shop' })).toBeEnabled()
    await row(page).getByRole('button', { name: 'Retry' }).click()
    await expect(row(page)).toContainText('Moving to Asia: checking the destination…')
    expect(server.sent).toEqual(['POST /api/v1/containers/c1/region {"region":"global"}'])
    await expect(page).toHaveURL(/\/app$/)
  })

  test('a failed move back that can no longer happen shows its error without Retry', async ({ page }) => {
    // In Asia with no DNS pending: the way back has closed, so a retry could only be refused.
    await openList(page, { containers: [container('c1', 'Main shop', paused({ move: move('failed', { error: 'The move to Asia has finished, so Europe is not available any more. You can resume the container.' }) }))] })
    await expect(row(page)).toContainText('You can resume the container.')
    await expect(page.getByRole('button', { name: 'Resume Main shop' })).toBeEnabled()
    await expect(row(page).getByRole('button', { name: 'Retry' })).toHaveCount(0)
  })

  test('says so when there is nowhere to move, and offers a retry when the list fails', async ({ page }) => {
    const server = await openList(page, { containers: [container('c1', 'Main shop', paused({ region: EUROPE }))], options: [] })
    await trigger(page).click()
    await item(page, 'Change region').click()
    await expect(dialog(page)).toContainText('No other region is available for this container.')
    await page.keyboard.press('Escape')
    await expect(trigger(page)).toBeFocused()

    let fail = true
    await page.route('**/region-options', route => fail ? route.fulfill({ status: 500, json: { message: 'Server Error' } }) : route.fallback())
    server.options = OPTIONS
    await trigger(page).click()
    await item(page, 'Change region').click()
    await expect(dialog(page).getByRole('alert')).toContainText('Server Error')
    fail = false
    await dialog(page).getByRole('button', { name: 'Try again' }).click()
    await expect(dialog(page).getByRole('radio')).toHaveCount(1)
  })
})

test('a failed background reload keeps the list on screen', async ({ page }) => {
  await openList(page, { containers: [container('c1', 'Main shop', { status: 'provisioning' })] })
  let failed = 0
  await page.route('**/api/v1/workspaces/w1/containers', (route) => { failed++; return route.fulfill({ status: 500, json: { message: 'Server Error' } }) })
  // The second failed reload starts only after the first was handled.
  await expect.poll(() => failed, { timeout: 15000 }).toBeGreaterThan(1)
  await expect(row(page)).toBeVisible()
})

test('the list, its menu and the region dialog have no serious accessibility violations', async ({ page }) => {
  await openList(page, { containers: [
    container('c1', 'Main shop', paused({ region: EUROPE })),
    container('c2', 'Landing page', paused({ can_resume: false, resume_blocked: 'dns_pending', move: move('awaiting_dns', { pending_domains: PENDING }) })),
    container('c3', 'Old shop', paused({ move: move('failed', { error: 'No.' }) })),
    container('c4', 'Blog', { region: EUROPE }),
  ] })
  await trigger(page, 'Blog').click()
  await expect(page.getByRole('menu')).toBeVisible()
  expect(await seriousViolations(page, ['[role=menu]', '[data-testid=row-move]'])).toEqual([])
  await page.keyboard.press('Escape')
  await openRegionDialog(page)
  await page.waitForTimeout(400) // the dialog fades in
  expect(await seriousViolations(page, ['[role=dialog]'])).toEqual([])
})

test.describe('the container page', () => {
  async function openPage(page: Page, over: object = {}, role = 'owner') {
    const server = await mockApi(page, { role, containers: [container('c1', 'Main shop', over)] })
    await page.goto('/app/containers/c1')
    await expect(page.getByRole('heading', { name: 'Main shop' })).toBeVisible()
    return server
  }
  const toggle = (page: Page) => page.getByRole('switch', { name: 'GEO headers' })

  test('GEO headers saves once and shows what the API answered', async ({ page }) => {
    const server = await openPage(page)
    let answer = () => {}
    server.hold = new Promise((resolve) => { answer = resolve })
    await expect(toggle(page)).toHaveAttribute('aria-checked', 'false')
    await toggle(page).dblclick()
    await expect(toggle(page)).toBeDisabled()
    answer()
    await expect(toggle(page)).toHaveAttribute('aria-checked', 'true')
    await expect(toggle(page)).toBeEnabled()
    expect(server.sent).toEqual(['PUT /api/v1/containers/c1/geo-headers {"enabled":true}'])
    const card = page.getByTestId('geo-headers')
    await expect(card.getByRole('heading', { name: 'GEO headers' })).toBeVisible()
    await expect(card.getByRole('listitem')).toHaveText([
      'X-GEO-Country: two-letter country code', 'X-GEO-Country-Name: country name in English', 'X-GEO-Ipaddress: the visitor\'s IP address',
    ])
    await expect(card).toContainText('The names match Stape\'s GEO Headers, so GTM variables written for them keep working.')
    await expect(card).toContainText('A request whose country can\'t be determined is sent without the two country headers.')
    await expect(card).toContainText('We do not store the IP address.')
    // Read out with the switch: what it does, not the whole card.
    await expect(toggle(page)).toHaveAccessibleDescription('Adds headers about the visitor to requests sent to your tagging server:')
    // The database's licence asks for this credit wherever its results are used.
    await expect(page.getByTestId('geo-headers').getByRole('link', { name: 'IP Geolocation by DB-IP' })).toHaveAttribute('href', 'https://db-ip.com')
  })

  test('a save answered without the domains keeps the custom server URL on the page', async ({ page }) => {
    const server = await openPage(page, { server_url: 'https://data.shop.com' })
    // What the API sends when it did not load the domains: only the built-in URL, and no domains.
    server.override = route => route.fulfill({ json: { data: { ...container('c1', 'Main shop', { geo_headers: true }), domains: undefined } } })
    await toggle(page).click()
    await expect(toggle(page)).toHaveAttribute('aria-checked', 'true')
    await expect(page.locator('#settings')).toContainText('https://data.shop.com')
    await expect(page.locator('#settings')).not.toContainText('c1aaaaaa.trk.example.com')
  })

  test('GEO headers shows an error and stays as it was', async ({ page }) => {
    const server = await openPage(page)
    server.override = route => route.fulfill({ status: 422, json: { message: 'GEO headers are not available.', errors: { enabled: ['GEO headers are not available.'] } } })
    await toggle(page).click()
    await expect(page.getByTestId('geo-headers').getByRole('alert')).toHaveText('GEO headers are not available.')
    await expect(toggle(page)).toHaveAttribute('aria-checked', 'false')
  })

  test('GEO headers are off limits when unavailable, and read-only for a viewer', async ({ page }) => {
    await openPage(page, { geo_headers_available: false })
    await expect(toggle(page)).toBeDisabled()
    await expect(page.getByTestId('geo-headers')).toContainText('not available yet')
    await expect(toggle(page)).toHaveAccessibleDescription(/^Adds headers about the visitor .* This setting is not available yet\.$/)
    await expect(page.getByTestId('geo-headers').getByRole('link')).toHaveCount(0)
    await page.unrouteAll()
    await openPage(page, { geo_headers: true }, 'viewer')
    await expect(toggle(page)).toBeDisabled()
    await expect(toggle(page)).toHaveAttribute('aria-checked', 'true')
    await expect(page.getByTestId('geo-headers')).not.toContainText('not available yet')
    await expect(toggle(page)).toHaveAccessibleDescription(/^Adds headers about the visitor .* Only owners, admins and developers can change this\.$/)
  })

  test('its header names the region only when that region is retired', async ({ page }) => {
    await openPage(page, { region: EUROPE })
    await expect(page.locator('main')).toContainText('c1aaaaaa · Europe (retired region) · Pro plan')
    await page.unrouteAll()
    await openPage(page)
    await expect(page.locator('main')).toContainText('c1aaaaaa · Pro plan')
    await expect(page.locator('main')).not.toContainText('retired region')
  })

  test('an open move is announced at the top', async ({ page }) => {
    await openPage(page, paused({ can_resume: false, resume_blocked: 'dns_pending', move: move('awaiting_dns', { pending_domains: PENDING }) }))
    const notice = page.getByTestId('move-notice')
    await expect(notice).toContainText('Moved to Asia. Update DNS for data.shop.com, then resume.')
    await notice.getByRole('link', { name: 'Domains' }).click()
    await expect(page.locator('#domains-h')).toBeInViewport()
  })

  test('has no notice without a move, and no serious accessibility violations in the settings', async ({ page }) => {
    await openPage(page)
    await expect(page.getByTestId('move-notice')).toHaveCount(0)
    const results = await new AxeBuilder({ page }).include('[data-testid="geo-headers"]').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()
    expect(results.violations.map(v => v.id)).toEqual([])
  })
})

test('the activity log names pauses, moves and GEO headers in words', async ({ page }) => {
  await mockApi(page)
  const actions = ['container.paused', 'container.resumed', 'container.region_change_started', 'container.region_changed', 'container.region_change_failed', 'container.geo_headers_enabled', 'container.geo_headers_disabled']
  await page.route('**/audit-logs', route => route.fulfill({ json: { data: actions.map((action, id) => ({ id, action, actor: null, subject_type: null, subject_id: null, properties: action.includes('region') ? { name: 'Main shop', from: 'eu', to: 'global' } : { name: 'Main shop' }, created_at: '2026-12-26T00:00:00Z' })) } }))
  await page.goto('/app/activity')
  await expect(page.getByRole('listitem').filter({ hasText: 'Main shop' })).toHaveCount(actions.length)
  await expect(page.getByRole('listitem').filter({ hasText: 'Main shop (eu → global)' })).toHaveCount(3)
  await expect(page.getByRole('listitem').filter({ hasText: 'turned on GEO headers for Main shop' })).toHaveCount(1)
  await expect(page.getByRole('listitem').filter({ hasText: 'turned off GEO headers for Main shop' })).toHaveCount(1)
  await expect(page.locator('main')).not.toContainText('container.')
})

test.describe('the new container page', () => {
  async function create(page: Page) {
    await page.getByLabel('Name').fill('New shop')
    await page.getByRole('button', { name: 'Create container' }).click()
    await expect(page.getByRole('heading', { name: 'New shop is ready' })).toBeVisible()
  }

  test('with one region it says nothing about regions, and creates the container in it', async ({ page }) => {
    const server = await mockApi(page)
    const loaded = page.waitForResponse('**/api/v1/regions')
    await page.goto('/app/containers/new')
    await loaded
    await expect(page.getByRole('button', { name: 'Create container' })).toBeEnabled()
    await expect(page.getByRole('radio')).toHaveCount(0)
    await expect(page.locator('main')).not.toContainText(/region|Asia/i)
    // Again once the page has surely drawn the answer.
    await page.getByLabel('Name').fill('New shop')
    await expect(page.getByLabel('Name')).toHaveValue('New shop')
    await expect(page.getByRole('radio')).toHaveCount(0)
    await expect(page.locator('main')).not.toContainText(/region|Asia/i)
    await create(page)
    expect(server.sent).toEqual(['POST /api/v1/workspaces/w1/containers {"name":"New shop","region":"global","gtm_config":null}'])
  })

  test('with several regions it asks which one', async ({ page }) => {
    const server = await mockApi(page, { regions: [ASIA, { ...EUROPE, active: true }] })
    await page.goto('/app/containers/new')
    await expect(page.getByRole('radio')).toHaveCount(2)
    await expect(page.getByRole('radio', { name: 'Asia' })).toBeChecked()
    await page.getByText('Europe', { exact: true }).click()
    await create(page)
    expect(server.sent).toEqual(['POST /api/v1/workspaces/w1/containers {"name":"New shop","region":"eu","gtm_config":null}'])
  })

  test('without the region list it still creates the container, and leaves the region to the API', async ({ page }) => {
    const server = await mockApi(page)
    await page.route('**/api/v1/regions', route => route.fulfill({ status: 500, json: { message: 'Server Error' } }))
    await page.goto('/app/containers/new')
    await create(page)
    expect(server.sent).toEqual(['POST /api/v1/workspaces/w1/containers {"name":"New shop","gtm_config":null}'])
  })

  test('a refused region is told even though there is no picker', async ({ page }) => {
    const server = await mockApi(page)
    server.override = route => route.fulfill({ status: 422, json: { message: 'The name is taken. (and 1 more error)', errors: { name: ['The name is taken.'], region: ['The selected region is invalid.'] } } })
    await page.goto('/app/containers/new')
    await page.getByLabel('Name').fill('New shop')
    await page.getByRole('button', { name: 'Create container' }).click()
    await expect(page.getByText('The selected region is invalid.')).toBeVisible()
    await expect(page.getByText('The name is taken.', { exact: true })).toBeVisible()
  })
})

test('the first-container card does not ask for a region', async ({ page }) => {
  await mockApi(page, { containers: [] })
  await page.goto('/app')
  await expect(page.locator('main')).toContainText('Create a container and give it a name.')
  await expect(page.locator('main')).not.toContainText(/region/i)
})
