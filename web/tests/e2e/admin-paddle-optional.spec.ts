import { expect, test, type Page } from '@playwright/test'

const unset = { set: false, hint: '' }

/** Sign-in and the admin check, mocked: nothing here reaches a real server. */
async function asAdmin(page: Page, handle: (pathname: string, method: string) => { status?: number, json: unknown } | null) {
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
    return route.fulfill(handle(pathname, route.request().method()) ?? { status: 404, json: { message: 'Not mocked.' } })
  })
}

function gateway(key: string, label: string, extra: Record<string, unknown> = {}) {
  return {
    key, label, currency: 'USD', renews: 'auto', sandbox: true, configured: true, missing: [], enabled: true, switched_on: true,
    live_subscriptions: 0, added: true, fields: [], sandbox_switch: true, sandbox_source: 'panel', webhook_url: null, ...extra,
  }
}

test('the admin settings page has no Paddle section, even when Paddle has no keys', async ({ page }, testInfo) => {
  test.skip(!['desktop', 'mobile'].includes(testInfo.project.name), 'the admin pages have no WebGL or motion of their own')
  await asAdmin(page, (pathname) => {
    if (pathname === '/api/v1/plans' || pathname === '/api/v1/regions') return { json: { data: [] } }
    if (pathname !== '/api/v1/admin/settings') return null
    return { json: { data: {
      company: { legal_name: '', address: '', tax_id: '', support_email: '', logo_url: '', whatsapp: '' },
      signup: { open: true, require_verification: false, allowed_domains: [] },
      defaults: { region: 'global', plan: 'free' },
      limits: { warn_percent: 80, warn2_percent: 100, block_percent: 110, grace_days: 3 },
      maintenance: { enabled: false, message: '' },
      tracking: { gtm_id: '', gtm_server_url: '', meta_pixel_id: '', google_ads_id: '' },
      followups: {
        enabled: false, test_mode: true, test_email: '', test_phone: '',
        resend_api_key: { ...unset }, resend_webhook_secret: { ...unset }, sms_api_key: { ...unset }, sms_daily_codes: 300,
        webhook_url: 'https://api.example.com/resend/webhook',
      },
      mail: { host: '', port: 587, username: '', password: { ...unset }, encryption: 'tls', from_address: '', from_name: '' },
      billing: {
        bdt_per_usd: 122, bdt_rate_auto: true, bdt_rate_updated_at: '', bdt_rate_source: '', usd_enabled: true, last_sync_at: '',
        periods: { quarter: { enabled: true, discount: 5 }, half: { enabled: true, discount: 10 }, year: { enabled: true, discount: 17 } },
      },
      // The API still reports Paddle's state; the page no longer shows it.
      paddle: { environment: 'sandbox', api_key: false, client_side_token: false, webhook_secret: false, webhook_url: 'https://api.example.com/paddle/webhook', last_webhook_at: null, last_sync_at: null },
    } } }
  })

  await page.goto('/admin/settings')
  await expect(page.getByRole('heading', { name: 'Billing periods and currency' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Paddle', exact: true })).toHaveCount(0)
  await expect(page.getByText('Missing', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: /Sync subscriptions/ })).toHaveCount(0)
})

test('a connected Paddle is synced from its own card on the Payment gateways page', async ({ page }, testInfo) => {
  test.skip(!['desktop', 'mobile'].includes(testInfo.project.name), 'the admin pages have no WebGL or motion of their own')
  const calls: string[] = []
  await asAdmin(page, (pathname, method) => {
    if (pathname === '/api/v1/admin/payment-gateways') {
      return { json: { data: [gateway('paddle', 'Paddle'), gateway('bkash', 'bKash', { currency: 'BDT', renews: 'invoice' })] } }
    }
    if (pathname === '/api/v1/admin/settings/paddle/sync' && method === 'POST') {
      calls.push(pathname)
      return { json: { message: 'Synced 3 subscriptions and 12 invoices.', data: {} } }
    }
    return null
  })

  await page.goto('/admin/payment-gateways')
  const paddle = page.getByTestId('gateway-card-paddle')
  await expect(paddle).toBeVisible()
  // Only Paddle is synced this way.
  await expect(page.getByTestId('gateway-card-bkash').getByRole('button', { name: 'Sync now' })).toHaveCount(0)

  await paddle.getByRole('button', { name: 'Sync now' }).click()
  await expect(paddle).toContainText('Synced 3 subscriptions and 12 invoices.')
  expect(calls).toEqual(['/api/v1/admin/settings/paddle/sync'])
})
