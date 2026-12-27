import { expect, test, type Page } from '@playwright/test'

/**
 * Account rules against a mocked API (nothing here reaches a real server): one workspace per account, a verified
 * email before any container, the admin's own container count for one customer, and the arrow cursor over text.
 */
const USAGE = { requests: 0, container_requests: 0, limit: 15_000, percent: 0, state: 'ok', window_started_at: '2026-08-01T00:00:00Z', window_ends_at: '2026-09-01T00:00:00Z', grace_ends_at: null }
const CHARTS = { days: 7, from: '2026-08-01', to: '2026-08-02', requests: [], requests_total: 0, events: [], events_total: 0, purchases: [], purchases_total: 0, events_since: '2026-08-01T00:00:00Z' }
const INTENT = { plan: 'pro', interval: 'month', currency: 'BDT' }

type Me = { needs_verification?: boolean, intended_plan?: typeof INTENT | null, workspaces?: { id: string, name: string, owner_id: number, role: string }[] }

async function mockDashboard(page: Page, me: Me = {}) {
  const posts: string[] = []
  await page.route(url => url.pathname.startsWith('/sanctum/'), route => route.fulfill({ status: 204 }))
  await page.route(url => url.pathname.startsWith('/api/'), (route) => {
    const { pathname } = new URL(route.request().url())
    if (route.request().method() !== 'GET') posts.push(`${route.request().method()} ${pathname}`)
    if (pathname === '/api/v1/me') {
      return route.fulfill({ json: {
        user: { id: 1, name: 'Ada', email: 'ada@example.com', email_verified: !me.needs_verification, needs_verification: !!me.needs_verification, current_workspace_id: 'w1', is_admin: false, intended_plan: me.intended_plan ?? null },
        workspaces: me.workspaces ?? [{ id: 'w1', name: 'Ada\'s workspace', owner_id: 1, role: 'owner' }],
      } })
    }
    if (pathname === '/api/v1/workspaces/w1/containers') return route.fulfill({ json: { data: [] } })
    if (pathname === '/api/v1/workspaces/w1/usage') return route.fulfill({ json: { data: CHARTS } })
    if (pathname === '/api/v1/regions') return route.fulfill({ json: { data: [{ id: 1, code: 'global', name: 'Asia', location: 'Asia', active: true }] } })
    if (pathname === '/api/v1/plans') return route.fulfill({ json: { data: [] } })
    return route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
  })
  return posts
}

const desktopOnly = (name: string) => !['desktop'].includes(name)

test('an account has one workspace: its name shows, and nothing offers a second one', async ({ page }, testInfo) => {
  test.skip(desktopOnly(testInfo.project.name), 'the workspace name sits in the desktop top bar')
  await mockDashboard(page)
  await page.goto('/app')

  await expect(page.getByTestId('workspace-name')).toContainText('Ada\'s workspace')
  await expect(page.getByRole('button', { name: /workspace/i })).toHaveCount(0)
  await expect(page.getByText('New workspace')).toHaveCount(0)
})

test('a member of someone else\'s workspace can switch, and still cannot create one', async ({ page }, testInfo) => {
  test.skip(desktopOnly(testInfo.project.name), 'the workspace switcher sits in the desktop top bar')
  const posts = await mockDashboard(page, { workspaces: [
    { id: 'w1', name: 'Ada\'s workspace', owner_id: 1, role: 'owner' },
    { id: 'w2', name: 'Client shop', owner_id: 2, role: 'developer' },
  ] })
  await page.goto('/app')

  await page.getByRole('button', { name: 'Ada\'s workspace' }).click()
  await expect(page.getByRole('option')).toHaveText(['Ada\'s workspace', 'Client shop'])
  await expect(page.getByText('New workspace')).toHaveCount(0)
  await expect(page.getByPlaceholder('Workspace name')).toHaveCount(0)
  expect(posts).toEqual([])
})

test('someone who picked a plan at sign-up still verifies their email before making a container', async ({ page }, testInfo) => {
  test.skip(desktopOnly(testInfo.project.name), 'one layout is enough for this rule')
  const posts = await mockDashboard(page, { needs_verification: true, intended_plan: INTENT })
  await page.goto('/app/containers/new')

  await expect(page.getByRole('status').filter({ hasText: 'Check your inbox to verify' })).toContainText('ada@example.com')
  await expect(page.getByRole('button', { name: 'Resend email' })).toBeVisible()
  await expect(page.getByText('Verify your email address to create containers.')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Create container' })).toBeDisabled()
  await expect(page.getByLabel('GTM config string (optional)')).toBeVisible()
  expect(posts).toEqual([])
})

test('a verified account can fill in and send the new-container form', async ({ page }, testInfo) => {
  test.skip(desktopOnly(testInfo.project.name), 'one layout is enough for this rule')
  await mockDashboard(page)
  await page.goto('/app/containers/new')

  await expect(page.getByText('Check your inbox to verify')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Create container' })).toBeEnabled()
})

test('text shows the arrow cursor; the typing cursor is kept for fields', async ({ page }, testInfo) => {
  test.skip(desktopOnly(testInfo.project.name), 'a mouse cursor needs a desktop')
  await mockDashboard(page)
  await page.goto('/app/containers/new')
  const cursor = (selector: string) => page.locator(selector).first().evaluate(el => getComputedStyle(el).cursor)

  expect(await cursor('main h1')).toBe('default')
  expect(await cursor('main p')).toBe('default')
  expect(await cursor('label[for="name"]')).toBe('default')
  expect(await cursor('input#name')).toBe('text')
  expect(await cursor('textarea#cfg')).toBe('text')
  expect(await cursor('main a')).toBe('pointer')

  await page.goto('/')
  expect(await cursor('h1')).toBe('default')
  expect(await cursor('main p')).toBe('default')
})

test('an admin gives one customer their own container count, and takes it back', async ({ page }, testInfo) => {
  test.skip(desktopOnly(testInfo.project.name), 'the admin pages have no WebGL or motion of their own')
  const plan = {
    code: 'free', name: 'Free', comp: null, past_due: false,
    limits: { requests: 15_000, plan_requests: 15_000, containers: 1 as number | null, plan_containers: 1, domains_per_container: 1 },
    request_limit_override: null, container_limit_override: null as number | null,
    usage: { requests: 0, state: 'ok', window_ends_at: '2026-09-01T00:00:00Z' },
  }
  const customer = () => ({
    id: 'w9', name: 'Shop', billing_country: null, suspended: false, suspended_at: null, suspended_reason: null, created_at: '2026-08-01T00:00:00Z',
    owner: { id: 9, name: 'Grace', email: 'grace@example.com', email_verified: true, disabled: false },
    containers_by_status: { running: 1 }, members: [], domains: [], subscriptions: [], billing: null,
    containers: [{ id: 'c1', public_id: 'c1aaaaaa', name: 'Main shop', status: 'running', limit_state: 'ok', region: { id: 1, code: 'global', name: 'Asia', active: true }, plan: { code: 'free', name: 'Free' }, period_requests: 0, usage: USAGE, created_at: '2026-08-01T00:00:00Z' }],
    plan,
  })
  const sent: unknown[] = []
  await page.route(url => url.pathname.startsWith('/sanctum/'), route => route.fulfill({ status: 204 }))
  await page.route(url => url.pathname.startsWith('/api/'), (route) => {
    const { pathname } = new URL(route.request().url())
    if (pathname === '/api/v1/me') {
      return route.fulfill({ json: {
        user: { id: 1, name: 'Ada', email: 'ada@example.com', email_verified: true, needs_verification: false, two_factor_enabled: true, current_workspace_id: 'w1', is_admin: true, intended_plan: null },
        workspaces: [{ id: 'w1', name: 'Shop', owner_id: 1, role: 'owner' }],
      } })
    }
    if (pathname === '/api/v1/admin/ping') return route.fulfill({ json: { ok: true } })
    if (pathname === '/api/v1/plans') return route.fulfill({ json: { data: [] } })
    if (pathname === '/api/v1/admin/customers/w9/limits' && route.request().method() === 'PUT') {
      const body = route.request().postDataJSON()
      sent.push(body)
      plan.container_limit_override = body.container_limit
      plan.limits.containers = body.container_limit ?? plan.limits.plan_containers
      return route.fulfill({ json: { data: customer() } })
    }
    if (pathname === '/api/v1/admin/customers/w9/activity') return route.fulfill({ json: { data: [] } })
    if (pathname === '/api/v1/admin/customers/w9') return route.fulfill({ json: { data: customer() } })
    return route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
  })
  await page.goto('/admin/customers/w9')
  const row = page.getByTestId('container-count')
  await expect(row).toContainText('1 of 1')
  await expect(row).not.toContainText('Custom')

  await row.getByRole('button', { name: 'Set custom containers' }).click()
  const field = page.getByLabel('Containers', { exact: true })
  await expect(field).toHaveAttribute('min', '1')
  await field.fill('3')
  await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click()

  await expect(row).toContainText('Custom')
  await expect(row).toContainText('1 of 3')
  await expect(row).toContainText('(plan 1)')
  await expect(page.getByTestId('account-plan')).toContainText('1 of 3 containers')

  await row.getByRole('button', { name: 'Use plan count' }).click()
  await expect(row).toContainText('1 of 1')
  await expect(row).not.toContainText('Custom')
  expect(sent).toEqual([{ container_limit: 3 }, { container_limit: null }])
})
