<script setup lang="ts">
import type { Plan, Region } from '~/utils/types'
import { monthsOf, periodLabel, takaFor } from '~/utils/billing-periods'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Settings · Admin · Trackr' })

interface Secret { set: boolean, hint: string }
interface SettingsData {
  company: { legal_name: string, address: string, tax_id: string, support_email: string, logo_url: string, whatsapp: string }
  signup: { open: boolean, require_verification: boolean, allowed_domains: string[] }
  followups: {
    enabled: boolean, test_mode: boolean, test_email: string, test_phone: string
    resend_api_key: Secret, resend_webhook_secret: Secret, sms_api_key: Secret, sms_daily_codes: number, webhook_url: string
  } & Record<TimingKey, number>
  defaults: { region: string, plan: string }
  limits: { warn_percent: number, warn2_percent: number, block_percent: number, grace_days: number }
  maintenance: { enabled: boolean, message: string }
  tracking: { gtm_id: string, gtm_server_url: string, meta_pixel_id: string, google_ads_id: string }
  mail: { host: string, port: number, username: string, password: Secret, encryption: string, from_address: string, from_name: string }
  billing: {
    last_sync_at: string
    bdt_per_usd: number
    bdt_rate_auto: boolean
    bdt_rate_updated_at: string
    bdt_rate_source: string
    usd_enabled: boolean
    periods: Record<'quarter' | 'half' | 'year', { enabled: boolean, discount: number }>
  }
  paddle?: PaddleStatus
}
interface PaddleStatus {
  environment: 'sandbox' | 'live'
  api_key: boolean
  client_side_token: boolean
  webhook_secret: boolean
  webhook_url: string
  last_webhook_at: string | null
  last_sync_at: string | null
}

const toast = useToast()
const data = ref<SettingsData | null>(null)
const errors = ref<Record<string, string[]>>({})
const saving = ref<string | null>(null)
const regions = ref<Region[]>([])
const plans = ref<Plan[]>([])
const domainsText = ref('')
const mailPassword = ref('')
const FOLLOWUP_KEYS = ['resend_api_key', 'resend_webhook_secret', 'sms_api_key'] as const
type FollowUpKey = typeof FOLLOWUP_KEYS[number]
/** What is typed into the three key boxes; never filled from the server, which only says whether a key is saved. */
const followUpKeys = ref<Record<FollowUpKey, string>>({ resend_api_key: '', resend_webhook_secret: '', sms_api_key: '' })
/** When each follow-up goes out. A group is one kind of reminder; its fields are saved under followups.<key>. */
const TIMING_GROUPS = [
  { title: 'Email not confirmed', unit: 'Days after sign-up.', fields: [
    { key: 'day_unverified_1', label: 'First reminder', min: 1, max: 60 },
    { key: 'day_unverified_3', label: 'Second reminder, with SMS', min: 1, max: 60 },
    { key: 'day_unverified_7', label: 'Third reminder', min: 1, max: 60 },
  ] },
  { title: 'No container yet', unit: 'Days after sign-up, or after the email was confirmed.', fields: [
    { key: 'day_no_container_1', label: 'First reminder', min: 1, max: 60 },
    { key: 'day_no_container_4', label: 'Second reminder', min: 1, max: 60 },
  ] },
  { title: 'Container waiting for its config', unit: 'Days after the container was created.', fields: [
    { key: 'day_awaiting_config_1', label: 'First reminder', min: 1, max: 60 },
    { key: 'day_awaiting_config_3', label: 'Second reminder', min: 1, max: 60 },
  ] },
  { title: 'Stayed away with setup unfinished', unit: 'Days since the last visit.', fields: [
    { key: 'day_away_3', label: 'Reminder', min: 1, max: 60 },
  ] },
  { title: 'Container stopped receiving data', unit: 'Hours without a single request, 24 to 168.', fields: [
    { key: 'data_stopped_hours', label: 'Alert after', min: 24, max: 168 },
  ] },
  { title: 'SMS hours', unit: 'Bangladesh time, 0 to 24. A disconnected-domain alert goes at any hour.', fields: [
    { key: 'sms_from_hour', label: 'From', min: 0, max: 23 },
    { key: 'sms_until_hour', label: 'Until', min: 1, max: 24 },
  ] },
] as const
type TimingKey = typeof TIMING_GROUPS[number]['fields'][number]['key']
const testTo = ref('')
const platform = usePlatform()

function set(d: SettingsData) {
  data.value = d
  domainsText.value = d.signup.allowed_domains.join('\n')
  mailPassword.value = ''
  followUpKeys.value = { resend_api_key: '', resend_webhook_secret: '', sms_api_key: '' }
}
onMounted(async () => {
  const [s, r, p] = await Promise.all([
    api<{ data: SettingsData }>('/api/v1/admin/settings'),
    api<{ data: Region[] }>('/api/v1/regions'),
    api<{ data: Plan[] }>('/api/v1/plans'),
  ])
  set(s.data)
  regions.value = r.data
  plans.value = p.data
})

async function save(section: string, body: Record<string, any>) {
  errors.value = {}
  saving.value = section
  try {
    set((await api<{ data: SettingsData }>('/api/v1/admin/settings', { method: 'PATCH', body })).data)
    toast.ok('Settings saved')
    if (['maintenance', 'signup', 'company', 'billing', 'tracking'].includes(section)) platform.load(true)
  } catch (e) {
    const err = toApiError(e)
    errors.value = err.errors
    if (!Object.keys(err.errors).length) toast.bad(err.message)
  } finally { saving.value = null }
}
const LONGER = ['quarter', 'half', 'year'] as const
/** What Pro costs for a period at the discount being typed, so the admin sees the effect before saving. */
function example(i: typeof LONGER[number]) {
  const pro = plans.value.find(p => p.code === 'pro')?.bdt?.month
  const d = data.value?.billing.periods[i]
  if (!pro || !d) return ''
  return `Pro: ৳${new Intl.NumberFormat('en-US').format(takaFor(pro, { interval: i, months: monthsOf(i), discount: Number(d.discount) || 0 }))}`
}
const rateHint = computed(() => {
  const b = data.value?.billing
  const base = 'Taka shown beside USD when a plan has no taka price. Nobody is charged at this rate.'
  if (!b?.bdt_rate_auto) return `${base} Typed by hand.`
  return b.bdt_rate_updated_at
    ? `${base} Updated ${fmtDate(b.bdt_rate_updated_at)} from ${b.bdt_rate_source}; checked every 6 hours.`
    : `${base} Updates within 6 hours from a daily market rate.`
})
function saveBilling() {
  const b = data.value!.billing
  // While the rate updates itself, don't send back the rate this page loaded: it may be older than the feed's.
  save('billing', { billing: { usd_enabled: b.usd_enabled, bdt_rate_auto: b.bdt_rate_auto, periods: b.periods, ...(b.bdt_rate_auto ? {} : { bdt_per_usd: b.bdt_per_usd }) } })
}
function saveSignup() {
  save('signup', { signup: { open: data.value!.signup.open, require_verification: data.value!.signup.require_verification, allowed_domains: domainsText.value.split(/[\s,]+/).filter(Boolean) } })
}
function saveTracking() {
  const t = data.value!.tracking
  const clean = (v: string) => v.trim()
  save('tracking', { tracking: {
    gtm_id: clean(t.gtm_id).toUpperCase(),
    gtm_server_url: clean(t.gtm_server_url),
    meta_pixel_id: clean(t.meta_pixel_id),
    google_ads_id: clean(t.google_ads_id).toUpperCase(),
  } })
}
function saveFollowUps() {
  const f = data.value!.followups
  // An empty key box keeps the saved key.
  const keys = Object.fromEntries(FOLLOWUP_KEYS.map(k => [k, followUpKeys.value[k].trim() || null]))
  save('followups', { followups: { enabled: f.enabled, test_mode: f.test_mode, test_email: f.test_email, test_phone: f.test_phone, sms_daily_codes: f.sms_daily_codes, ...keys } })
}
function saveTimings() {
  const f = data.value!.followups
  save('followups', { followups: Object.fromEntries(TIMING_GROUPS.flatMap(g => g.fields.map(t => [t.key, f[t.key]]))) })
}
function keyHint(k: FollowUpKey, unset: string) {
  const s = data.value!.followups[k]
  return s.set ? `Saved (ends in ${s.hint}). Leave empty to keep it.` : unset
}
function saveMail() {
  const { password: _p, ...mail } = data.value!.mail
  save('mail', { mail: { ...mail, password: mailPassword.value || null } })
}
async function sendTest() {
  try {
    const res = await api<{ message: string }>('/api/v1/admin/settings/test-email', { method: 'POST', body: { to: testTo.value } })
    toast.ok(res.message)
  } catch (e) {
    const err = toApiError(e)
    toast.bad(err.errors.to?.[0] ?? err.message)
  }
}
const syncing = ref(false)
async function paddleSync() {
  syncing.value = true
  try {
    const res = await api<{ message: string, data: SettingsData }>('/api/v1/admin/settings/paddle/sync', { method: 'POST' })
    data.value!.paddle = res.data.paddle
    toast.ok(res.message || 'Synced with Paddle')
  } catch (e) { toast.bad(toApiError(e).message) } finally { syncing.value = false }
}
async function copyWebhookUrl() {
  await navigator.clipboard.writeText(data.value!.paddle!.webhook_url)
  toast.ok('Webhook URL copied')
}

const err = (k: string) => errors.value[k]
</script>

<template>
  <div>
    <AdminPageHeader title="Settings" subtitle="Platform-wide settings. Changes apply at once and are recorded in the audit log." />
    <div v-if="!data" class="card mt-6 h-64 animate-pulse" />
    <div v-else class="mt-6 space-y-6">
      <section class="card p-6">
        <h2 class="font-display text-lg font-semibold">Company</h2>
        <p class="mt-1 text-sm text-muted">Shown on invoices and emails. The support email and WhatsApp number also appear in the app's Help menu.</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <UiField id="s-legal" label="Legal name" :error="err('company.legal_name')"><input id="s-legal" v-model="data.company.legal_name" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-tax" label="Tax ID" :error="err('company.tax_id')"><input id="s-tax" v-model="data.company.tax_id" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-support" label="Support email" :error="err('company.support_email')"><input id="s-support" v-model="data.company.support_email" type="email" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-whatsapp" label="WhatsApp support number" hint="With country code, e.g. +880 1711 000000. Leave empty to hide WhatsApp support." :error="err('company.whatsapp')"><input id="s-whatsapp" v-model="data.company.whatsapp" inputmode="tel" placeholder="+880 1711 000000" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-logo" label="Logo URL" :error="err('company.logo_url')"><input id="s-logo" v-model="data.company.logo_url" type="url" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-address" label="Address" class="sm:col-span-2" :error="err('company.address')"><textarea id="s-address" v-model="data.company.address" rows="3" class="input mt-1.5 w-full" /></UiField>
        </div>
        <button class="btn-ghost mt-4" :disabled="saving === 'company'" @click="save('company', { company: data.company })">Save company</button>
      </section>

      <section class="card p-6">
        <h2 class="font-display text-lg font-semibold">Sign-up</h2>
        <label class="mt-4 flex items-center gap-3 text-sm">
          <input v-model="data.signup.open" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]">
          Anyone can create an account
        </label>
        <p class="mt-1 text-xs text-faint">When closed, only people with a pending invitation can sign up.</p>
        <label class="mt-4 flex items-center gap-3 text-sm">
          <input v-model="data.signup.require_verification" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]">
          Require email verification for new sign-ups
        </label>
        <p class="mt-1 text-xs text-faint">Turn on only after a test email reaches a Gmail inbox. Existing users stay verified.</p>
        <UiField id="s-domains" class="mt-4" label="Allowed email domains (optional)" hint="One per line. Leave empty to allow any domain." :error="err('signup.allowed_domains')">
          <textarea id="s-domains" v-model="domainsText" rows="3" class="input mono mt-1.5 w-full text-xs" placeholder="acme.com" />
        </UiField>
        <button class="btn-ghost mt-4" :disabled="saving === 'signup'" @click="saveSignup">Save sign-up</button>
      </section>

      <section class="card p-6" data-testid="followup-settings">
        <h2 class="font-display text-lg font-semibold">Follow-ups</h2>
        <p class="mt-1 text-sm text-muted">Reminder emails and SMS: unconfirmed email, no container, unfinished setup, disconnected domain, data stopped, payment due, limit reached. Checked every hour; each message goes once. <NuxtLink to="/admin/followup-texts" class="text-signal hover:underline">Edit the message texts</NuxtLink>.</p>
        <label class="mt-4 flex items-center gap-3 text-sm">
          <input v-model="data.followups.enabled" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]">
          Send follow-ups
        </label>
        <label class="mt-4 flex items-center gap-3 text-sm">
          <input v-model="data.followups.test_mode" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]">
          Test mode
        </label>
        <p class="mt-1 text-xs text-faint">In test mode nothing reaches customers: every email goes to the test address and every SMS to the test number. With no test address or number, nothing is sent.</p>
        <p v-if="data.followups.enabled && !data.followups.test_mode" class="mt-3 rounded-lg bg-warn/10 px-3 py-2 text-sm text-warn">Live: after saving, customers receive these messages.</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <UiField id="f-email" label="Test email address" :error="err('followups.test_email')"><input id="f-email" v-model="data.followups.test_email" type="email" class="input mt-1.5 w-full"></UiField>
          <UiField id="f-phone" label="Test mobile number" hint="As +8801XXXXXXXXX." :error="err('followups.test_phone')"><input id="f-phone" v-model="data.followups.test_phone" type="tel" class="input mono mt-1.5 w-full" placeholder="+8801712345678"></UiField>
        </div>
        <h3 class="mt-6 text-sm font-semibold">Sending</h3>
        <p class="mt-1 text-xs text-faint">The keys are stored encrypted and are never shown again after saving.</p>
        <div class="mt-3 grid gap-4 sm:grid-cols-2">
          <UiField id="f-resend" label="Resend API key" :hint="keyHint('resend_api_key', 'Not set: follow-up emails go through the normal email server below.')" :error="err('followups.resend_api_key')">
            <input id="f-resend" v-model="followUpKeys.resend_api_key" type="password" class="input mono mt-1.5 w-full" autocomplete="new-password" placeholder="re_…">
          </UiField>
          <UiField id="f-resend-secret" label="Resend webhook signing secret" :hint="keyHint('resend_webhook_secret', 'Not set: bounces and spam complaints are not recorded.')" :error="err('followups.resend_webhook_secret')">
            <input id="f-resend-secret" v-model="followUpKeys.resend_webhook_secret" type="password" class="input mono mt-1.5 w-full" autocomplete="new-password" placeholder="whsec_…">
          </UiField>
          <UiField id="f-sms" label="SMSFlow BD API key" :hint="keyHint('sms_api_key', 'Not set: no SMS is sent, and phone numbers cannot be confirmed.')" :error="err('followups.sms_api_key')">
            <input id="f-sms" v-model="followUpKeys.sms_api_key" type="password" class="input mono mt-1.5 w-full" autocomplete="new-password">
          </UiField>
          <UiField id="f-codes" label="Phone codes per day, all users together" hint="Past this number no more codes are sent that day, and admins are alerted." :error="err('followups.sms_daily_codes')">
            <input id="f-codes" v-model.number="data.followups.sms_daily_codes" type="number" min="1" max="100000" class="input mt-1.5 w-full">
          </UiField>
        </div>
        <p class="mt-3 text-xs text-faint">In Resend, add a webhook to <span class="mono select-all text-fg" data-testid="resend-webhook-url">{{ data.followups.webhook_url }}</span> for the events <span class="mono">email.bounced</span> and <span class="mono">email.complained</span>, then paste its signing secret above.</p>
        <div class="mt-4 flex flex-wrap items-center gap-2">
          <button class="btn-ghost" :disabled="saving === 'followups'" @click="saveFollowUps">Save follow-ups</button>
          <button v-if="data.followups.resend_api_key.set" class="btn-ghost text-bad" :disabled="saving === 'followups'" @click="save('followups', { followups: { resend_api_key: { clear: true } } })">Remove Resend key</button>
          <button v-if="data.followups.resend_webhook_secret.set" class="btn-ghost text-bad" :disabled="saving === 'followups'" @click="save('followups', { followups: { resend_webhook_secret: { clear: true } } })">Remove webhook secret</button>
          <button v-if="data.followups.sms_api_key.set" class="btn-ghost text-bad" :disabled="saving === 'followups'" @click="save('followups', { followups: { sms_api_key: { clear: true } } })">Remove SMS key</button>
        </div>
        <h3 class="mt-6 text-sm font-semibold">Timing</h3>
        <p class="mt-1 text-xs text-faint">Each reminder is sent once, on its day or up to 48 hours after it. A changed day applies from the next hourly check and never sends a reminder twice. The texts that name a time take it from here, as <span class="mono">:days</span> and <span class="mono">:hours</span>.</p>
        <div class="mt-3 grid gap-x-8 gap-y-5 lg:grid-cols-2">
          <fieldset v-for="g in TIMING_GROUPS" :key="g.title" class="min-w-0">
            <legend class="text-sm font-medium">{{ g.title }}</legend>
            <p class="text-xs text-faint">{{ g.unit }}</p>
            <div class="mt-2 grid grid-cols-3 items-end gap-3">
              <UiField v-for="t in g.fields" :id="`t-${t.key}`" :key="t.key" :label="t.label">
                <input :id="`t-${t.key}`" v-model.number="data.followups[t.key]" type="number" :min="t.min" :max="t.max" class="input mt-1.5 w-full" :aria-invalid="!!err(`followups.${t.key}`)">
              </UiField>
            </div>
            <template v-for="t in g.fields" :key="t.key">
              <p v-if="err(`followups.${t.key}`)" class="mt-1.5 text-xs text-bad">{{ t.label }}: {{ err(`followups.${t.key}`)![0] }}</p>
            </template>
          </fieldset>
        </div>
        <div class="mt-4">
          <button class="btn-ghost" :disabled="saving === 'followups'" @click="saveTimings">Save timings</button>
        </div>
      </section>

      <section class="card p-6">
        <h2 class="font-display text-lg font-semibold">Defaults for new containers</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <UiField id="s-region" label="Region" :error="err('defaults.region')">
            <select id="s-region" v-model="data.defaults.region" class="input mt-1.5 w-full"><option v-for="r in regions" :key="r.code" :value="r.code">{{ r.name }}</option></select>
          </UiField>
          <UiField id="s-plan" label="Plan" :error="err('defaults.plan')">
            <select id="s-plan" v-model="data.defaults.plan" class="input mt-1.5 w-full"><option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option></select>
          </UiField>
        </div>
        <button class="btn-ghost mt-4" :disabled="saving === 'defaults'" @click="save('defaults', { defaults: data.defaults })">Save defaults</button>
      </section>

      <section class="card p-6">
        <h2 class="font-display text-lg font-semibold">Usage limits</h2>
        <p class="mt-1 text-sm text-muted">Warnings go to the workspace's owners, admins and developers. Free containers are blocked at the block level; paid ones after the grace period.</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-4">
          <UiField id="s-w1" label="First warning (%)" :error="err('limits.warn_percent')"><input id="s-w1" v-model.number="data.limits.warn_percent" type="number" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-w2" label="Second warning (%)" :error="err('limits.warn2_percent')"><input id="s-w2" v-model.number="data.limits.warn2_percent" type="number" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-block" label="Block at (%)" :error="err('limits.block_percent')"><input id="s-block" v-model.number="data.limits.block_percent" type="number" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-grace" label="Grace for paid (days)" :error="err('limits.grace_days')"><input id="s-grace" v-model.number="data.limits.grace_days" type="number" class="input mt-1.5 w-full"></UiField>
        </div>
        <button class="btn-ghost mt-4" :disabled="saving === 'limits'" @click="save('limits', { limits: data.limits })">Save limits</button>
      </section>

      <section class="card p-6">
        <h2 class="font-display text-lg font-semibold">Maintenance banner</h2>
        <label class="mt-4 flex items-center gap-3 text-sm">
          <input v-model="data.maintenance.enabled" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]">
          Show the banner on every customer's dashboard
        </label>
        <UiField id="s-maint" class="mt-4" label="Message" :error="err('maintenance.message')">
          <textarea id="s-maint" v-model="data.maintenance.message" rows="2" class="input mt-1.5 w-full" placeholder="Planned maintenance, 02:00–02:30 UTC." />
        </UiField>
        <button class="btn-ghost mt-4" :disabled="saving === 'maintenance'" @click="save('maintenance', { maintenance: data.maintenance })">Save banner</button>
      </section>

      <section class="card p-6" data-testid="tracking-settings">
        <h2 class="font-display text-lg font-semibold">Tracking tags</h2>
        <p class="mt-1 text-sm text-muted">trackr.bd's own marketing tags. They load on the website, sign-up and dashboard, never on the admin panel. Leave an ID empty to turn that tag off. If your GTM container already fires the Meta Pixel or Google Ads tag, leave that one empty here so events are not counted twice.</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <UiField id="s-gtm" label="Google Tag Manager container ID" hint="The web container, e.g. GTM-ABC1234." :error="err('tracking.gtm_id')">
            <input id="s-gtm" v-model="data.tracking.gtm_id" class="input mono mt-1.5 w-full" placeholder="GTM-XXXXXXX" autocomplete="off" spellcheck="false">
          </UiField>
          <UiField id="s-gtm-url" label="Load GTM from (optional)" hint="A server container on our own domain, e.g. https://data.trackr.bd. Empty loads gtm.js from Google." :error="err('tracking.gtm_server_url')">
            <input id="s-gtm-url" v-model="data.tracking.gtm_server_url" type="url" class="input mono mt-1.5 w-full" placeholder="https://data.trackr.bd" autocomplete="off" spellcheck="false">
          </UiField>
          <UiField id="s-pixel" label="Meta Pixel ID" hint="The number from Events Manager → Data sources." :error="err('tracking.meta_pixel_id')">
            <input id="s-pixel" v-model="data.tracking.meta_pixel_id" inputmode="numeric" class="input mono mt-1.5 w-full" placeholder="123456789012345" autocomplete="off" spellcheck="false">
          </UiField>
          <UiField id="s-ads" label="Google Ads tag ID" hint="From Google Ads → Tools → Google tag, e.g. AW-123456789." :error="err('tracking.google_ads_id')">
            <input id="s-ads" v-model="data.tracking.google_ads_id" class="input mono mt-1.5 w-full" placeholder="AW-XXXXXXXXX" autocomplete="off" spellcheck="false">
          </UiField>
        </div>
        <button class="btn-ghost mt-4" :disabled="saving === 'tracking'" @click="saveTracking">Save tracking tags</button>
      </section>

      <section class="card p-6">
        <h2 class="font-display text-lg font-semibold">Email delivery</h2>
        <p class="mt-1 text-sm text-muted">SMTP server for every email Trackr sends. Empty host means the server's own mail settings are used.</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
          <UiField id="s-host" label="SMTP host" :error="err('mail.host')"><input id="s-host" v-model="data.mail.host" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-port" label="Port" :error="err('mail.port')"><input id="s-port" v-model.number="data.mail.port" type="number" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-enc" label="Encryption" :error="err('mail.encryption')">
            <select id="s-enc" v-model="data.mail.encryption" class="input mt-1.5 w-full"><option value="tls">TLS (STARTTLS)</option><option value="ssl">SSL</option><option value="">None</option></select>
          </UiField>
          <UiField id="s-user" label="Username" :error="err('mail.username')"><input id="s-user" v-model="data.mail.username" class="input mt-1.5 w-full" autocomplete="off"></UiField>
          <UiField id="s-pass" label="Password" :hint="data.mail.password.set ? `Saved (ends in ${data.mail.password.hint}). Leave empty to keep it.` : 'Not set.'" :error="err('mail.password')">
            <input id="s-pass" v-model="mailPassword" type="password" class="input mt-1.5 w-full" autocomplete="new-password">
          </UiField>
          <div />
          <UiField id="s-from" label="From address" :error="err('mail.from_address')"><input id="s-from" v-model="data.mail.from_address" type="email" class="input mt-1.5 w-full"></UiField>
          <UiField id="s-fromname" label="From name" :error="err('mail.from_name')"><input id="s-fromname" v-model="data.mail.from_name" class="input mt-1.5 w-full"></UiField>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-2">
          <button class="btn-ghost" :disabled="saving === 'mail'" @click="saveMail">Save email delivery</button>
          <button v-if="data.mail.password.set" class="btn-ghost text-bad" :disabled="saving === 'mail'" @click="save('mail', { mail: { password: { clear: true } } })">Remove password</button>
          <span class="mx-2 h-5 w-px bg-line" />
          <input v-model="testTo" type="email" class="input w-56" placeholder="you@example.com" aria-label="Send a test email to">
          <button class="btn-ghost" :disabled="!testTo" @click="sendTest">Send test email</button>
        </div>
      </section>

      <section class="card p-6" data-testid="billing-settings">
        <h2 class="font-display text-lg font-semibold">Billing periods and currency</h2>
        <p class="mt-1 text-sm text-muted">Monthly is always offered at each plan's monthly taka price (Plans). Longer periods cost the monthly price × months, less the discount here, in whole taka. Customers already on a period keep it; their renewals use the price on the day the invoice is issued.</p>
        <div class="mt-4 space-y-3">
          <div v-for="i in LONGER" :key="i" class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <label class="flex w-36 items-center gap-3 text-sm">
              <input v-model="data.billing.periods[i].enabled" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]" :aria-label="`Offer ${periodLabel(i)}`">
              {{ periodLabel(i) }}
            </label>
            <label class="flex items-center gap-2 text-sm text-muted">
              <input v-model.number="data.billing.periods[i].discount" type="number" min="0" max="90" step="1" class="input w-20" :aria-label="`${periodLabel(i)} discount, percent`">
              % off
            </label>
            <span class="mono text-xs text-faint">{{ example(i) }}</span>
            <p v-if="err(`billing.periods.${i}.discount`)" class="w-full text-xs text-bad">{{ err(`billing.periods.${i}.discount`)?.[0] }}</p>
          </div>
        </div>
        <label class="mt-6 flex items-center gap-3 text-sm">
          <input v-model="data.billing.usd_enabled" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]">
          Offer USD (Paddle, Stripe)
        </label>
        <p class="mt-1 text-xs text-faint">Off: the pricing table shows taka only and customers pay with taka payment methods. USD is monthly or yearly only. Subscriptions already paid in USD keep working.</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
          <UiField id="s-bdt-rate" label="BDT per USD (display)" :hint="rateHint" :error="err('billing.bdt_per_usd')"><input id="s-bdt-rate" v-model.number="data.billing.bdt_per_usd" type="number" min="1" max="1000" step="0.01" class="input mt-1.5 w-full" :readonly="data.billing.bdt_rate_auto" :class="data.billing.bdt_rate_auto && 'text-muted'"></UiField>
          <label class="flex items-center gap-3 self-center text-sm">
            <input v-model="data.billing.bdt_rate_auto" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]">
            Update automatically with today's rate
          </label>
        </div>
        <button class="btn-ghost mt-4" :disabled="saving === 'billing'" @click="saveBilling">Save billing</button>
      </section>

      <section class="card p-6">
        <h2 class="font-display text-lg font-semibold">Paddle</h2>
        <p class="mt-1 text-sm text-muted">Add or change the keys under <NuxtLink to="/admin/payment-gateways" class="text-signal hover:underline">Billing → Payment gateways</NuxtLink>.</p>
        <p v-if="!data.paddle" class="mt-4 text-sm text-muted">Billing is not set up yet.</p>
        <template v-else>
          <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
            <div><dt class="label">Environment</dt><dd class="mt-1 capitalize">{{ data.paddle.environment }}</dd></div>
            <div v-for="k in (['api_key', 'client_side_token', 'webhook_secret'] as const)" :key="k">
              <dt class="label">{{ { api_key: 'API key', client_side_token: 'Client-side token', webhook_secret: 'Webhook secret' }[k] }}</dt>
              <dd class="mt-1" :class="data.paddle[k] ? 'text-ok' : 'text-bad'">{{ data.paddle[k] ? 'Set' : 'Missing' }}</dd>
            </div>
            <div class="sm:col-span-2">
              <dt class="label">Webhook URL (add it as a notification destination in Paddle)</dt>
              <dd class="mt-1 flex items-center gap-2">
                <code class="mono truncate">{{ data.paddle.webhook_url }}</code>
                <button type="button" class="btn-ghost px-2 py-1 text-xs" @click="copyWebhookUrl">Copy</button>
              </dd>
            </div>
            <div><dt class="label">Last webhook</dt><dd class="mt-1">{{ data.paddle.last_webhook_at ? fmtDate(data.paddle.last_webhook_at) : 'None received yet' }}</dd></div>
            <div><dt class="label">Last sync</dt><dd class="mt-1">{{ data.paddle.last_sync_at ? fmtDate(data.paddle.last_sync_at) : 'Never' }}</dd></div>
          </dl>
          <button class="btn-ghost mt-5" :disabled="syncing || !data.paddle.api_key" @click="paddleSync">{{ syncing ? 'Syncing…' : 'Sync subscriptions and invoices now' }}</button>
        </template>
      </section>
    </div>
  </div>
</template>
