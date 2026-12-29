import { expect, test } from '@playwright/test'

type Text = { value: string, default: string, custom: boolean }
const text = (value: string): Text => ({ value, default: value, custom: false })

/** What GET /api/v1/admin/followup-texts answers, cut down to three messages. */
function messages() {
  return [
    {
      key: 'shared', label: 'Greeting, sign-off and unsubscribe line', channels: ['email'], urgent: false,
      placeholders: { greeting: ['name'], greeting_plain: [], salutation: [], unsubscribe: ['url'] },
      limits: { greeting: 80, greeting_plain: 80, salutation: 80, unsubscribe: 300 },
      texts: {
        bn: { greeting: text('হ্যালো :name,'), greeting_plain: text('হ্যালো,'), salutation: text('Trackr টিম'), unsubscribe: text('[আনসাবস্ক্রাইব করুন](:url)।') },
        en: { greeting: text('Hi :name,'), greeting_plain: text('Hello,'), salutation: text('The Trackr team'), unsubscribe: text('[Unsubscribe](:url).') },
      },
    },
    {
      key: 'data_stopped', label: 'No data for 48 hours', channels: ['email', 'sms'], urgent: false,
      placeholders: { subject: ['container'], lines: ['container'], action: [], reason: [], sms: ['container', 'site', 'url'] },
      limits: { subject: 150, lines: 5000, action: 40, reason: 300, sms: 480 },
      texts: {
        bn: { subject: text(':container ডেটা পাচ্ছে না'), lines: text('প্রথম অনুচ্ছেদ।\n\nদ্বিতীয় অনুচ্ছেদ।'), action: text('কন্টেইনার খুলুন'), reason: text('কারণ।'), sms: text('Trackr BD: :container ৪৮ ঘণ্টা ডেটা পায়নি। :site') },
        en: { subject: text(':container has stopped receiving data'), lines: text('First paragraph.\n\nSecond paragraph.'), action: text('Open the container'), reason: text('Because a container stopped.'), sms: text('Trackr BD: :container has received no data for 48 hours. :site') },
      },
    },
    {
      key: 'payment_due', label: 'Payment overdue', channels: ['sms'], urgent: false,
      placeholders: { sms: ['workspace', 'site', 'url'] }, limits: { sms: 480 },
      texts: { bn: { sms: text('Trackr BD: :workspace এর পেমেন্ট বাকি। :site/billing') }, en: { sms: text('Trackr BD: the payment for :workspace is overdue. :site/billing') } },
    },
  ]
}

/** The Follow-up texts page of the admin panel against a mocked API: nothing here reaches a real server. */
test('a follow-up text is previewed, saved and reset in the admin panel', async ({ page }, testInfo) => {
  test.skip(!['desktop', 'mobile'].includes(testInfo.project.name), 'the admin pages have no WebGL or motion of their own')
  const data = messages()
  const calls: { method: string, path: string, body: any }[] = []
  await page.route(url => url.pathname.startsWith('/sanctum/'), route => route.fulfill({ status: 204 }))
  await page.route(url => url.pathname.startsWith('/api/'), (route) => {
    const { pathname } = new URL(route.request().url())
    const method = route.request().method()
    if (pathname === '/api/v1/me') {
      return route.fulfill({ json: {
        user: { id: 1, name: 'Ada', email: 'ada@example.com', email_verified: true, needs_verification: false, two_factor_enabled: true, current_workspace_id: 'w1', is_admin: true, intended_plan: null },
        workspaces: [{ id: 'w1', name: 'Shop', owner_id: 1, role: 'owner' }],
      } })
    }
    if (pathname === '/api/v1/admin/ping') return route.fulfill({ json: { ok: true } })
    if (pathname === '/api/v1/admin/followup-texts') return route.fulfill({ json: { data: { locales: ['bn', 'en'], messages: data } } })

    const match = pathname.match(/^\/api\/v1\/admin\/followup-texts\/(\w+)\/(bn|en)(\/preview)?$/)
    if (!match) return route.fulfill({ status: 404, json: { message: 'Not mocked.' } })
    const [, key, locale, preview] = match
    const message = data.find(m => m.key === key)!
    const texts = (message.texts as Record<string, Record<string, Text>>)[locale]!
    const body = method === 'DELETE' ? null : route.request().postDataJSON()
    calls.push({ method, path: pathname, body })

    if (preview) {
      return route.fulfill({ json: { data: { subject: `Preview of: ${body.parts.subject}`, html: `<p>${body.parts.lines}</p>`, sms: `Preview SMS: ${body.parts.sms}` } } })
    }
    if (method === 'PUT' && String(body.parts.subject).includes(':host')) {
      return route.fulfill({ status: 422, json: { message: 'Unknown placeholder :host.', errors: { 'parts.subject': ['Unknown placeholder :host. This text can use: :container.'] } } })
    }
    for (const part of Object.keys(texts)) {
      const value = method === 'DELETE' ? texts[part]!.default : (body.parts[part] || texts[part]!.default)
      texts[part] = { value, default: texts[part]!.default, custom: value !== texts[part]!.default }
    }
    return route.fulfill({ json: { data: message } })
  })

  await page.goto('/admin/followup-texts')
  await expect(page.getByRole('heading', { name: 'Follow-up texts' })).toBeVisible()
  // SMS-only messages have just the SMS box.
  const payment = page.getByTestId('text-payment_due')
  await payment.getByRole('button', { name: 'Payment overdue' }).click()
  await expect(payment.getByLabel('SMS')).toHaveValue('Trackr BD: :workspace এর পেমেন্ট বাকি। :site/billing')
  await expect(payment.getByLabel('Subject')).toHaveCount(0)

  await page.getByRole('button', { name: 'English', exact: true }).click()
  const card = page.getByTestId('text-data_stopped')
  await expect(card.getByText('Edited')).toHaveCount(0)
  await card.getByRole('button', { name: 'No data for 48 hours' }).click()
  await expect(card.getByLabel('Subject')).toHaveValue(':container has stopped receiving data')
  await expect(card.getByLabel('Email text')).toHaveValue('First paragraph.\n\nSecond paragraph.')
  await expect(card).toContainText('Can use: :container, :site, :url')
  await expect(card.getByTestId('sms-count')).toHaveText('62 characters · 1 SMS')

  // A refused text shows why, under its box.
  await card.getByLabel('Subject').fill('Problem on :host')
  await card.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(card).toContainText('Unknown placeholder :host. This text can use: :container.')

  await card.getByLabel('Subject').fill('No data from :container')
  await card.getByLabel('SMS').fill('Trackr: :container is silent.')
  await card.getByRole('button', { name: 'Preview' }).click()
  const preview = card.getByTestId('preview')
  await expect(preview).toContainText('Preview of: No data from :container')
  await expect(preview).toContainText('Preview SMS: Trackr: :container is silent.')
  await expect(preview.frameLocator('iframe').locator('p')).toHaveText('First paragraph.\n\nSecond paragraph.')

  await card.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(card.getByText('Edited')).toBeVisible()
  const saved = calls.filter(c => c.method === 'PUT').at(-1)!
  expect(saved.path).toBe('/api/v1/admin/followup-texts/data_stopped/en')
  expect(saved.body).toEqual({ parts: {
    subject: 'No data from :container', lines: 'First paragraph.\n\nSecond paragraph.', action: 'Open the container',
    reason: 'Because a container stopped.', sms: 'Trackr: :container is silent.',
  } })

  await card.getByRole('button', { name: 'Reset to default' }).click()
  await expect(card.getByText('Edited')).toHaveCount(0)
  await expect(card.getByLabel('Subject')).toHaveValue(':container has stopped receiving data')
  expect(calls.at(-1)).toMatchObject({ method: 'DELETE', path: '/api/v1/admin/followup-texts/data_stopped/en' })
})
