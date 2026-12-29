import { expect, test } from '@playwright/test'

const unset = { set: false, hint: '' }
const TIMINGS = {
  day_unverified_1: 1, day_unverified_3: 3, day_unverified_7: 7, day_no_container_1: 1, day_no_container_4: 4,
  day_awaiting_config_1: 1, day_awaiting_config_3: 3, day_away_3: 3, data_stopped_hours: 48, sms_from_hour: 9, sms_until_hour: 21,
}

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
      webhook_url: 'https://api.example.com/resend/webhook', ...TIMINGS,
    },
    mail: { host: '', port: 587, username: '', password: { ...unset }, encryption: 'tls', from_address: '', from_name: '' },
    billing: {
      bdt_per_usd: 122, bdt_rate_auto: true, bdt_rate_updated_at: '', bdt_rate_source: '', usd_enabled: true, last_sync_at: '',
      periods: { quarter: { enabled: true, discount: 5 }, half: { enabled: true, discount: 10 }, year: { enabled: true, discount: 17 } },
    },
  }
}

/** The timings of the Follow-ups card of Admin → Settings against a mocked API: nothing here reaches a real server. */
test('the follow-up timings are changed and saved in the admin panel', async ({ page }, testInfo) => {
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
        // What the API does with a first reminder that is not earlier than the second.
        if (body.followups.day_unverified_1 >= body.followups.day_unverified_3) {
          const message = 'Enter a day from 1 to 60. A later reminder needs a later day than the one before it.'
          return route.fulfill({ status: 422, json: { message, errors: { 'followups.day_unverified_1': [message] } } })
        }
        Object.assign(data.followups, body.followups)
      }
      return route.fulfill({ json: { data } })
    }
    return route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
  })

  await page.goto('/admin/settings')
  const card = page.getByTestId('followup-settings')
  const unverified = card.getByRole('group', { name: 'Email not confirmed' })
  await expect(unverified.getByLabel('First reminder')).toHaveValue('1')
  await expect(unverified.getByLabel('Second reminder, with SMS')).toHaveValue('3')
  await expect(unverified.getByLabel('Third reminder')).toHaveValue('7')
  await expect(card.getByRole('group', { name: 'No container yet' }).getByLabel('Second reminder')).toHaveValue('4')
  await expect(card.getByRole('group', { name: 'Stayed away with setup unfinished' }).getByLabel('Reminder')).toHaveValue('3')

  await unverified.getByLabel('Second reminder, with SMS').fill('5')
  await card.getByRole('group', { name: 'Container stopped receiving data' }).getByLabel('Alert after').fill('72')
  await card.getByRole('group', { name: 'SMS hours' }).getByLabel('Until').fill('22')
  await card.getByRole('button', { name: 'Save timings' }).click()

  await expect.poll(() => saved.length).toBe(1)
  // Only the timings are sent: the switch, the test address and the keys are saved with their own button.
  expect(saved[0]).toEqual({ followups: { ...TIMINGS, day_unverified_3: 5, data_stopped_hours: 72, sms_until_hour: 22 } })
  await expect(unverified.getByLabel('Second reminder, with SMS')).toHaveValue('5')

  // A refused timing shows why, under its box, and keeps what was typed.
  await unverified.getByLabel('First reminder').fill('9')
  await card.getByRole('button', { name: 'Save timings' }).click()
  await expect(unverified).toContainText('A later reminder needs a later day than the one before it.')
  await expect(unverified.getByLabel('First reminder')).toHaveValue('9')
})
