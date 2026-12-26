import { expect, test } from '@playwright/test'

/** The admin containers list against a mocked API: nothing here reaches a real server. */
test('the region filter offers retired regions too, marked as such', async ({ page }, testInfo) => {
  test.skip(!['desktop', 'mobile'].includes(testInfo.project.name), 'the admin pages have no WebGL or motion of their own')
  const queries: string[] = []
  await page.route(url => url.pathname.startsWith('/sanctum/'), route => route.fulfill({ status: 204 }))
  await page.route(url => url.pathname.startsWith('/api/'), (route) => {
    const { pathname, searchParams } = new URL(route.request().url())
    if (pathname === '/api/v1/me') {
      return route.fulfill({ json: {
        user: { id: 1, name: 'Ada', email: 'ada@example.com', email_verified: true, needs_verification: false, two_factor_enabled: true, current_workspace_id: 'w1', is_admin: true, intended_plan: null },
        workspaces: [{ id: 'w1', name: 'Shop', owner_id: 1, role: 'owner' }],
      } })
    }
    if (pathname === '/api/v1/admin/regions') {
      return route.fulfill({ json: { data: [
        { id: 1, code: 'global', name: 'Asia', location: 'Asia', ingress_host: 'global.trk.example.com', active: true },
        { id: 2, code: 'eu', name: 'Europe', location: 'Europe', ingress_host: 'eu.trk.example.com', active: false },
      ] } })
    }
    if (pathname === '/api/v1/admin/ping') return route.fulfill({ json: { ok: true } })
    if (pathname === '/api/v1/plans') return route.fulfill({ json: { data: [] } })
    if (pathname === '/api/v1/admin/containers') {
      queries.push(searchParams.get('region') ?? '')
      return route.fulfill({ json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } } })
    }
    return route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
  })
  await page.goto('/admin/containers')
  const filter = page.getByLabel('Region')
  await expect(filter.getByRole('option')).toHaveText(['Any region', 'Asia', 'Europe (retired)'])
  await filter.selectOption('eu')
  await expect.poll(() => queries.at(-1)).toBe('eu')
})
