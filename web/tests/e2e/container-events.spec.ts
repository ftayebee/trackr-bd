import { expect, test, type Page } from '@playwright/test'

/** A container's page against a mocked API: nothing here reaches a real server. */
const POOL = {
  requests: 1200, container_requests: 600, limit: 500_000, percent: 1, state: 'ok',
  window_started_at: '2026-08-01T00:00:00Z', window_ends_at: '2026-09-01T00:00:00Z', grace_ends_at: null,
}
const CONTAINER = {
  id: 'c1', workspace_id: 'w1', name: 'Main shop', public_id: 'c1aaaaaa', status: 'running', has_config: true,
  gtm_container_id: 'GTM-TEST123', server_url: 'https://c1aaaaaa.trk.example.com', api_key_hint: 'trk_…abcd',
  region: { code: 'global', name: 'Asia', location: 'Asia', active: true },
  plan: { code: 'pro', name: 'Pro', domain_limit: 3 }, domains: [], usage: POOL, setup_progress: {},
}
const USAGE = {
  days: 30, from: '2026-08-01', to: '2026-08-02',
  requests: [{ date: '2026-08-01', count: 3 }, { date: '2026-08-02', count: 4 }], requests_total: 7,
  events: [{ name: 'page_view', count: 5 }, { name: 'purchase', count: 2 }], events_total: 7,
  purchases: [{ date: '2026-08-01', count: 2 }, { date: '2026-08-02', count: 0 }], purchases_total: 2,
  events_since: '2026-08-01T00:00:00Z',
}

/** Opens container c1; `usage` is what the usage endpoint answers. Returns the usage requests that were made. */
async function openContainer(page: Page, usage: object) {
  const asked: URLSearchParams[] = []
  await page.route(url => url.pathname.startsWith('/api/'), (route) => {
    const url = new URL(route.request().url())
    if (url.pathname === '/api/v1/me') {
      return route.fulfill({ json: {
        user: { id: 1, name: 'Ada', email: 'ada@example.com', email_verified: true, needs_verification: false, current_workspace_id: 'w1', is_admin: false, intended_plan: null },
        workspaces: [{ id: 'w1', name: 'Shop', owner_id: 1, role: 'owner' }],
      } })
    }
    if (url.pathname === '/api/v1/containers/c1') return route.fulfill({ json: { data: CONTAINER } })
    if (url.pathname === '/api/v1/workspaces/w1/usage') {
      asked.push(url.searchParams)
      return route.fulfill({ json: { data: usage } })
    }
    return route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
  })
  await page.goto('/app/containers/c1')
  await expect(page.getByTestId('event-charts')).toHaveAttribute('aria-busy', 'false')
  return asked
}

test("a container's page shows that container's top events and purchases", async ({ page }) => {
  const asked = await openContainer(page, USAGE)

  await expect(page.getByTestId('chart-events')).toContainText('page_view')
  await expect(page.getByTestId('chart-purchases').getByRole('img')).toHaveAccessibleName('Purchase events per day, last 30 days')
  expect(asked.map(q => q.get('container'))).toEqual(['c1'])

  await page.getByTestId('event-charts').getByRole('button', { name: '7 days' }).click()
  await expect.poll(() => asked.map(q => `${q.get('container')} ${q.get('days')}`)).toEqual(['c1 30', 'c1 7'])
})

test('an empty purchases chart says which plugin version counts confirmed orders', async ({ page }) => {
  await openContainer(page, { ...USAGE, purchases: [], purchases_total: 0 })
  await expect(page.getByTestId('chart-purchases')).toContainText('No purchases in the last 30 days. A shop whose plugin sends Purchase "When the order is confirmed" needs plugin 1.1.1 or newer for those orders to be counted.')
})

test('a container with nothing counted yet gets one line, not two empty charts', async ({ page }) => {
  await openContainer(page, { ...USAGE, events: [], events_total: 0, purchases: [], purchases_total: 0, events_since: null })
  await expect(page.getByTestId('events-none')).toContainText('No events counted for this container yet.')
  await expect(page.getByTestId('chart-events')).toHaveCount(0)
  await expect(page.getByTestId('chart-purchases')).toHaveCount(0)
})
