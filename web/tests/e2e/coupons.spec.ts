import { expect, test, type Page, type Route } from '@playwright/test'

/** Coupon codes against a mocked API: nothing here reaches a real server. */
async function mockApi(page: Page, admin: boolean, handle: (pathname: string, route: Route) => Promise<void> | void | undefined) {
  await page.route(url => url.pathname.startsWith('/sanctum/'), route => route.fulfill({ status: 204 }))
  await page.route(url => url.pathname.startsWith('/api/'), (route) => {
    const { pathname } = new URL(route.request().url())
    if (pathname === '/api/v1/me') {
      return route.fulfill({ json: {
        user: { id: 1, name: 'Ada', email: 'ada@example.com', email_verified: true, needs_verification: false, two_factor_enabled: true, current_workspace_id: 'w1', is_admin: admin, intended_plan: null },
        workspaces: [{ id: 'w1', name: 'Shop', owner_id: 1, role: 'owner' }],
      } })
    }
    if (pathname === '/api/v1/admin/ping') return route.fulfill({ json: { ok: true } })
    if (pathname === '/api/v1/plans' || pathname === '/api/v1/regions') return route.fulfill({ json: { data: [] } })
    return handle(pathname, route) ?? route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
  })
}

test('an admin creates a coupon and switches it off', async ({ page }, testInfo) => {
  test.skip(!['desktop', 'mobile'].includes(testInfo.project.name), 'the admin pages have no WebGL or motion of their own')
  const coupons: Record<string, any>[] = []
  const sent: Record<string, any>[] = []
  await mockApi(page, true, (pathname, route) => {
    const method = route.request().method()
    if (pathname === '/api/v1/admin/coupons' && method === 'POST') {
      const body = route.request().postDataJSON()
      sent.push(body)
      if (body.code.toUpperCase() === 'TAKEN') {
        return route.fulfill({ status: 422, json: { message: 'There is already a coupon with this code.', errors: { code: ['There is already a coupon with this code.'] } } })
      }
      coupons.push({ id: 1, ...body, code: body.code.toUpperCase(), label: '', redeemed_count: 0, state: 'live', created_at: '2027-01-01T00:00:00Z' })
      return route.fulfill({ status: 201, json: { data: coupons[0] } })
    }
    if (pathname === '/api/v1/admin/coupons/1' && method === 'PUT') {
      const body = route.request().postDataJSON()
      sent.push(body)
      Object.assign(coupons[0]!, body, { state: body.active ? 'live' : 'off' })
      return route.fulfill({ json: { data: coupons[0] } })
    }
    if (pathname === '/api/v1/admin/coupons') {
      return route.fulfill({ json: { data: coupons, meta: { current_page: 1, last_page: 1, per_page: 25, total: coupons.length, from: 1, to: coupons.length } } })
    }
  })

  await page.goto('/admin/coupons')
  await expect(page.getByText('No coupons yet.')).toBeVisible()
  await page.getByTestId('new-coupon').click()
  const form = page.getByRole('dialog')

  // A refused code shows why under its box, and keeps what was typed.
  await form.getByLabel('Code', { exact: true }).fill('taken')
  await form.getByRole('button', { name: 'Create coupon' }).click()
  await expect(form).toContainText('There is already a coupon with this code.')

  await form.getByLabel('Code', { exact: true }).fill('newyear27')
  await form.getByLabel('Discount', { exact: true }).selectOption('BDT')
  await form.getByLabel('Taka off', { exact: true }).fill('200')
  await form.getByLabel('Total uses', { exact: true }).fill('100')
  await form.getByRole('button', { name: 'Create coupon' }).click()

  // Taka are sent as poisha; a coupon is for new customers and switched on unless the admin says otherwise.
  await expect.poll(() => sent.length).toBe(2)
  expect(sent[1]).toEqual({
    code: 'newyear27', note: null, type: 'fixed', currency: 'BDT', value: 20000, max_redemptions: 100,
    starts_at: null, expires_at: null, new_customers_only: true, active: true,
  })
  const row = page.getByRole('row').filter({ hasText: 'NEWYEAR27' })
  await expect(row).toContainText('৳200 off')
  await expect(row).toContainText('0 / 100')
  await expect(row).toContainText('Live')

  await row.getByRole('button', { name: 'Switch off' }).click()
  await expect(row).toContainText('Off')
  expect(sent[2]).toMatchObject({ code: 'NEWYEAR27', value: 20000, active: false })
})

test('a customer applies a coupon code in the plan picker and pays less the first time', async ({ page }, testInfo) => {
  test.skip(!['desktop', 'mobile'].includes(testInfo.project.name), 'the plan picker has no WebGL or motion of its own')
  const option = (code: string, name: string, poisha: number | null) => ({
    code, name, request_limit: 500000, domain_limit: 3, container_limit: 3, features: [], prices: {},
    bdt: poisha ? { month: poisha } : {}, bdt_estimate: poisha ? { month: poisha / 100 } : {},
  })
  const checkouts: Record<string, any>[] = []
  await mockApi(page, false, (pathname, route) => {
    if (pathname === '/api/v1/workspaces/w1/plan') {
      return route.fulfill({ json: {
        plan: { code: 'free', name: 'Free' },
        limits: { requests: 10000, containers: 1, domains_per_container: 1, custom_requests: false },
        usage: { requests: 0, state: 'ok', window_started_at: null, window_ends_at: null, containers: [] },
        containers_count: 0, interval: null, status: null, next_billed_at: null, next_amount_cents: null, scheduled: null, cancel_at: null,
        past_due: false, paused_by_suspension: false, comped: false, comped_until: null, can_manage: true, gateway: null,
        gateways: [{ key: 'bkash', label: 'bKash', currency: 'BDT', renews: 'invoice' }], local: null, billing_phone: '01712345678',
        available: [option('free', 'Free', null), option('pro', 'Pro', 89900)],
      } })
    }
    if (pathname === '/api/v1/workspaces/w1/plan/coupon') {
      const { code } = route.request().postDataJSON()
      return code.toUpperCase() === 'NEWYEAR27'
        ? route.fulfill({ json: { code: 'NEWYEAR27', type: 'percent', value: 20, currency: null } })
        : route.fulfill({ status: 422, json: { message: 'This coupon code is not valid.', errors: { coupon: ['This coupon code is not valid.'] } } })
    }
    if (pathname === '/api/v1/workspaces/w1/plan/checkout') {
      checkouts.push(route.request().postDataJSON())
      return route.fulfill({ json: { redirect_url: '/app/billing' } })
    }
    if (pathname === '/api/v1/workspaces/w1/billing') return route.fulfill({ json: { email: 'ada@example.com' } })
    if (pathname.endsWith('/transactions') || pathname.endsWith('/gateway-invoices')) {
      return route.fulfill({ json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0, from: null, to: null } } })
    }
  })

  await page.goto('/app/billing?upgrade=1')
  const picker = page.getByRole('dialog')
  const pro = picker.locator('div.rounded-xl').filter({ hasText: 'Pro' }).filter({ has: page.getByRole('button', { name: 'Choose' }) })
  await expect(pro).toContainText('৳899 / month')

  await picker.getByLabel('Coupon code').fill('nope')
  await picker.getByRole('button', { name: 'Apply' }).click()
  await expect(picker.getByRole('alert')).toHaveText('This coupon code is not valid.')
  await expect(picker.getByTestId('plan-first-payment')).toHaveCount(0)

  await picker.getByLabel('Coupon code').fill('newyear27')
  await picker.getByRole('button', { name: 'Apply' }).click()
  await expect(picker.getByTestId('plan-coupon-applied')).toContainText('NEWYEAR27 · 20% off your first payment')
  // 20% of ৳899 is ৳179.80: ৳180 off, in whole taka. The renewal price stays in view.
  await expect(pro.getByTestId('plan-first-payment')).toHaveText('First payment ৳719, then ৳899 / month')

  await pro.getByRole('button', { name: 'Choose' }).click()
  await expect.poll(() => checkouts.length).toBe(1)
  expect(checkouts[0]).toMatchObject({ plan: 'pro', interval: 'month', gateway: 'bkash', coupon: 'NEWYEAR27' })
})
