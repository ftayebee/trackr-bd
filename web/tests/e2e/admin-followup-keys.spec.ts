import { expect, test } from '@playwright/test'

const unset = { set: false, hint: '' }

/** What GET /api/v1/admin/settings answers on a fresh install. */
function settings() {
  return {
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
  }
}

/** The Follow-ups card of Admin → Settings against a mocked API: nothing here reaches a real server. */
test('the Resend and SMS keys are typed, saved and removed in the admin panel', async ({ page }, testInfo) => {
  test.skip(!['desktop', 'mobile'].includes(testInfo.project.name), 'the admin pages have no WebGL or motion of their own')
  const data = settings()
  const saved: Record<string, any>[] = []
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
    if (pathname === '/api/v1/plans' || pathname === '/api/v1/regions') return route.fulfill({ json: { data: [] } })
    if (pathname === '/api/v1/admin/settings') {
      if (route.request().method() === 'PATCH') {
        const body = route.request().postDataJSON()
        saved.push(body)
        // What the API does with a key: keep it out of the answer, say that one is saved and how it ends.
        const key = body.followups?.sms_api_key
        if (typeof key === 'string') data.followups.sms_api_key = { set: true, hint: key.slice(-4) }
        else if (key?.clear) data.followups.sms_api_key = { ...unset }
        if (typeof body.followups?.sms_daily_codes === 'number') data.followups.sms_daily_codes = body.followups.sms_daily_codes
      }
      return route.fulfill({ json: { data } })
    }
    return route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
  })

  await page.goto('/admin/settings')
  const card = page.getByTestId('followup-settings')
  await expect(card.getByTestId('resend-webhook-url')).toHaveText('https://api.example.com/resend/webhook')
  await expect(card).toContainText('Not set: no SMS is sent, and phone numbers cannot be confirmed.')
  await expect(card.getByRole('button', { name: 'Remove SMS key' })).toHaveCount(0)

  await card.getByLabel('SMSFlow BD API key').fill('sk_e2e_key_wxyz')
  await card.getByLabel('Phone codes per day, all users together').fill('50')
  await card.getByRole('button', { name: 'Save follow-ups' }).click()

  await expect.poll(() => saved.length).toBe(1)
  expect(saved[0]).toEqual({ followups: {
    enabled: false, test_mode: true, test_email: '', test_phone: '', sms_daily_codes: 50,
    resend_api_key: null, resend_webhook_secret: null, sms_api_key: 'sk_e2e_key_wxyz',
  } })
  // Saved: the box is empty again and only the last four characters are shown.
  await expect(card.getByLabel('SMSFlow BD API key')).toHaveValue('')
  await expect(card).toContainText('Saved (ends in wxyz). Leave empty to keep it.')

  await card.getByRole('button', { name: 'Remove SMS key' }).click()
  await expect.poll(() => saved.length).toBe(2)
  expect(saved[1]).toEqual({ followups: { sms_api_key: { clear: true } } })
  await expect(card.getByRole('button', { name: 'Remove SMS key' })).toHaveCount(0)
})
