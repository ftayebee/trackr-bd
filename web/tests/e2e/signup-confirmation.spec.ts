import { expect, test, type Page } from '@playwright/test'

const unset = { set: false, hint: '' }

/** A signed-in person against a mocked API: nothing here reaches a real server. */
async function mockApi(page: Page, user: Record<string, unknown>, handle: (pathname: string, method: string, body: any) => { status?: number, json?: unknown } | null) {
  await page.route(url => url.pathname.startsWith('/sanctum/'), route => route.fulfill({ status: 204 }))
  await page.route(url => url.pathname.startsWith('/api/') || url.pathname.startsWith('/auth/'), (route) => {
    const { pathname } = new URL(route.request().url())
    const method = route.request().method()
    if (pathname === '/api/v1/me') {
      return route.fulfill({ json: {
        user: { id: 1, name: 'Ada', email: 'ada@example.com', email_verified: true, needs_verification: false, two_factor_enabled: true, current_workspace_id: 'w1', is_admin: false, intended_plan: null, ...user },
        workspaces: [{ id: 'w1', name: 'Shop', owner_id: 1, role: 'owner' }],
      } })
    }
    if (pathname === '/api/v1/admin/ping') return route.fulfill({ json: { ok: true } })
    const answer = handle(pathname, method, method === 'GET' ? null : route.request().postDataJSON())
    return route.fulfill(answer ?? { status: 404, json: { message: 'Not mocked.' } })
  })
}

const only = (name: string) => !['desktop', 'mobile'].includes(name)

test('someone waiting to confirm their email is told to look in the spam folder', async ({ page }, testInfo) => {
  test.skip(only(testInfo.project.name), 'no WebGL or motion on this page')
  const sent: string[] = []
  await mockApi(page, { email_verified: false, needs_verification: true }, (pathname, method) => {
    if (pathname === '/api/v1/workspaces/w1/containers') return { json: { data: [] } }
    if (pathname === '/auth/email/verification-notification' && method === 'POST') {
      sent.push(pathname)
      return { status: 202, json: {} }
    }
    return null
  })

  await page.goto('/app')
  const banner = page.getByTestId('verify-banner')
  await expect(banner).toContainText('Check your inbox to verify ada@example.com')
  await expect(banner).toContainText('Spam')
  await expect(banner).toContainText('Verify your email address')

  await banner.getByRole('button', { name: 'Resend email' }).click()
  await expect.poll(() => sent.length).toBe(1)
  // Pressing again and again sends identical emails, which mail providers treat as spam.
  await expect(banner.getByRole('button', { name: 'Sent. Check again in a minute.' })).toBeDisabled()
})

test('an expired confirmation link offers a new one without promising a lifetime', async ({ page }, testInfo) => {
  test.skip(only(testInfo.project.name), 'no WebGL or motion on this page')
  await mockApi(page, { email_verified: false, needs_verification: true }, (pathname) => {
    if (pathname.startsWith('/auth/email/verify/')) return { status: 403, json: { message: 'Invalid signature.' } }
    return null
  })

  await page.goto(`/verify-email?id=1&hash=abc&expires=${Math.floor(Date.now() / 1000) + 600}&signature=def`)
  await expect(page.getByRole('heading', { name: 'This link has expired.' })).toBeVisible()
  await expect(page.locator('body')).not.toContainText('60 minutes')
  await expect(page.locator('body')).toContainText('Spam')
  await expect(page.getByRole('button', { name: 'Send a new link' })).toBeVisible()
})

test('the lifetime of the confirmation link is set on the admin Sign-up card', async ({ page }, testInfo) => {
  test.skip(only(testInfo.project.name), 'no WebGL or motion on this page')
  const data = {
    company: { legal_name: '', address: '', tax_id: '', support_email: '', logo_url: '', whatsapp: '' },
    signup: { open: true, require_verification: true, verify_link_hours: 72, allowed_domains: [] },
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
  }
  const saved: any[] = []
  await mockApi(page, { is_admin: true }, (pathname, method, body) => {
    if (pathname === '/api/v1/plans' || pathname === '/api/v1/regions' || pathname === '/api/v1/platform') return pathname.endsWith('platform') ? null : { json: { data: [] } }
    if (pathname !== '/api/v1/admin/settings') return null
    if (method === 'PATCH') {
      saved.push(body)
      Object.assign(data.signup, body.signup)
    }
    return { json: { data } }
  })

  await page.goto('/admin/settings')
  const hours = page.getByLabel('Confirmation link works for (hours)')
  await expect(hours).toHaveValue('72')
  await hours.fill('48')
  await page.getByRole('button', { name: 'Save sign-up' }).click()

  await expect.poll(() => saved.length).toBe(1)
  expect(saved[0]).toEqual({ signup: { open: true, require_verification: true, verify_link_hours: 48, allowed_domains: [] } })
  await expect(hours).toHaveValue('48')
})
