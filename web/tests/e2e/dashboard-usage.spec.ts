import { expect, test, type Page } from '@playwright/test'

/** The Containers page against a mocked API: nothing here reaches a real server. */
const POOL = {
  requests: 1200, container_requests: 600, limit: 500_000, percent: 1, state: 'ok',
  window_started_at: '2026-08-01T00:00:00Z', window_ends_at: '2026-09-01T00:00:00Z', grace_ends_at: null,
}
const container = (id: string, name: string) => ({ id, name, public_id: `${id}aaaaaa`, status: 'running', domains_count: 1, gtm_container_id: null, usage: POOL })
const USAGE = {
  days: 7, from: '2026-08-01', to: '2026-08-02',
  requests: [{ date: '2026-08-01', count: 3 }, { date: '2026-08-02', count: 4 }], requests_total: 7,
  events: [{ name: 'page_view', count: 5 }], events_total: 5,
  purchases: [{ date: '2026-08-01', count: 0 }, { date: '2026-08-02', count: 0 }], purchases_total: 0,
  events_since: '2026-08-01T00:00:00Z',
}

async function openDashboard(page: Page) {
  const server = { containers: [container('c1', 'Main shop'), container('c2', 'Landing page')] }
  await page.route(url => url.pathname.startsWith('/api/'), (route) => {
    const url = new URL(route.request().url())
    if (url.pathname === '/api/v1/me') {
      return route.fulfill({ json: {
        user: { id: 1, name: 'Ada', email: 'ada@example.com', email_verified: true, needs_verification: false, current_workspace_id: 'w1', is_admin: false, intended_plan: null },
        workspaces: [{ id: 'w1', name: 'Shop', owner_id: 1, role: 'owner' }],
      } })
    }
    if (url.pathname === '/api/v1/workspaces/w1/containers') return route.fulfill({ json: { data: server.containers } })
    if (url.pathname === '/api/v1/workspaces/w1/usage') {
      const id = url.searchParams.get('container')
      if (id && !server.containers.some(c => c.id === id)) return route.fulfill({ status: 404, json: { message: 'Not found.' } })
      return route.fulfill({ json: { data: USAGE } })
    }
    return route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
  })
  await page.goto('/app')
  await expect(page.getByTestId('chart-requests')).toContainText('7')
  return server
}

test('a filter on a container deleted meanwhile goes back to all containers', async ({ page }) => {
  const server = await openDashboard(page)
  const filter = page.getByLabel('Container', { exact: true })
  await filter.selectOption('c2')
  await expect(page.getByTestId('usage-charts')).toHaveAttribute('aria-busy', 'false')

  server.containers = server.containers.filter(c => c.id !== 'c2')
  await page.getByRole('button', { name: '90 days' }).click()

  await expect(filter).toHaveValue('')
  await expect(filter.locator('option')).toHaveText(['All containers', 'Main shop'])
  await expect(page.getByTestId('chart-requests')).toBeVisible()
  await expect(page.getByTestId('usage-retry')).toHaveCount(0)
})

test('the reset date reads the same everywhere on the page', async ({ page }) => {
  await openDashboard(page)
  await expect(page.getByTestId('account-requests')).toContainText('resets 1 Sep')
  await expect(page.getByTestId('quota-card')).toContainText('1 Sep')
  await expect(page.locator('main')).not.toContainText('Sept')
})

test('top events and purchases are not on this page: each container page has its own', async ({ page }) => {
  await openDashboard(page)
  await expect(page.getByTestId('chart-requests')).toContainText("Top events and purchases are on each container's page.")
  await expect(page.getByTestId('chart-events')).toHaveCount(0)
  await expect(page.getByTestId('chart-purchases')).toHaveCount(0)
})
