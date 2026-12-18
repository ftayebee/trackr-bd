<script setup lang="ts">
import type { AdminGatewayInvoice, AdminGatewaySubscription, PaymentGatewayRow } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Payment gateways · Admin · Trackr' })

const route = useRoute()
const router = useRouter()
const toast = useToast()
const tab = computed(() => (['subscriptions', 'invoices'].includes(route.query.tab as string) ? route.query.tab as string : 'gateways'))
function setTab(t: string) {
  router.replace({ query: t === 'gateways' ? {} : { tab: t } })
}

const gateways = ref<PaymentGatewayRow[]>([])
const loadError = ref('')
const busy = ref<string | null>(null)
const tests = ref<Record<string, { ok: boolean, message: string }>>({})

async function load() {
  try { gateways.value = (await api<{ data: PaymentGatewayRow[] }>('/api/v1/admin/payment-gateways')).data } catch (e) { loadError.value = toApiError(e).message }
}
onMounted(load)

async function toggle(g: PaymentGatewayRow) {
  const on = !g.enabled
  if (!on && g.live_subscriptions > 0 && !confirm(`Turn off ${g.label}? Existing subscriptions keep running; new payments with ${g.label} stop.`)) return
  busy.value = g.key
  try {
    const row = (await api<{ data: PaymentGatewayRow }>(`/api/v1/admin/payment-gateways/${g.key}`, { method: 'PATCH', body: { enabled: on } })).data
    gateways.value = gateways.value.map(x => (x.key === row.key ? row : x))
    toast.ok(`${g.label} ${on ? 'is on' : 'is off'}`)
  } catch (e) {
    const err = toApiError(e)
    toast.bad(err.errors.enabled?.[0] ?? err.message)
  } finally { busy.value = null }
}

const shown = computed(() => splitGateways(gateways.value))

// One dialog adds a gateway (type picked first) or edits an added one's keys. Secrets are never sent back, so their
// fields start empty.
const dialog = ref(false)
const adding = ref(false)
const editing = ref<string | null>(null)
const current = computed(() => gateways.value.find(g => g.key === editing.value) ?? null)
const inputs = ref<Record<string, string>>({})
const removing = ref<string[]>([])
/** The mode to save; null = go back to the api/.env setting. */
const sandbox = ref<boolean | null>(true)
const formError = ref('')

function focusFirst() {
  // The newest dialog: one that is closing may still be on the page.
  nextTick(() => [...document.querySelectorAll<HTMLElement>('[role=dialog]')].pop()?.querySelector<HTMLElement>('select, form input')?.focus())
}

function openAdd() {
  adding.value = true
  editing.value = null
  formError.value = ''
  dialog.value = true
  focusFirst()
}

function pickType(key: string) {
  const g = gateways.value.find(x => x.key === key)
  if (g) openKeys(g, true)
  else editing.value = null
}

function openKeys(g: PaymentGatewayRow, add = false) {
  adding.value = add
  dialog.value = true
  editing.value = g.key
  inputs.value = Object.fromEntries(g.fields.map(f => [f.name, f.secret ? '' : f.value]))
  removing.value = []
  sandbox.value = g.sandbox
  formError.value = ''
  if (!add) focusFirst() // after the state change, so the form is there (adding keeps focus on the type picker)
}

function toggleRemove(name: string) {
  removing.value = removing.value.includes(name) ? removing.value.filter(n => n !== name) : [...removing.value, name]
}

async function saveKeys(g: PaymentGatewayRow) {
  busy.value = `keys-${g.key}`
  formError.value = ''
  // The dialog may be closed, or opened for another gateway, before the save comes back.
  const wasAdding = adding.value
  const stillHere = () => dialog.value && editing.value === g.key
  try {
    const mode = !g.sandbox_switch ? undefined : sandbox.value === null ? (g.sandbox_source === 'panel' ? null : undefined) : sandbox.value !== g.sandbox ? sandbox.value : undefined
    const body = credentialsBody(g.fields, inputs.value, removing.value, mode)
    const row = (await api<{ data: PaymentGatewayRow }>(`/api/v1/admin/payment-gateways/${g.key}/credentials`, { method: 'PUT', body: { ...body } })).data
    gateways.value = gateways.value.map(x => (x.key === row.key ? row : x))
    delete tests.value[g.key]
    if (stillHere()) dialog.value = false
    const what = wasAdding ? `${g.label} added` : `${g.label} keys saved`
    toast.ok(row.configured ? (wasAdding ? `${what}. Switch it on when you're ready.` : what) : `${what}. Still to fill in: ${row.missing.join(', ')}`)
  } catch (e) {
    const err = toApiError(e)
    const message = Object.values(err.errors).flat()[0] ?? err.message
    if (stillHere()) formError.value = message
    else toast.bad(`${g.label}: ${message}`)
  } finally { busy.value = null }
}

function placeholder(f: PaymentGatewayRow['fields'][number]) {
  if (f.source === 'panel') return f.secret ? `Saved ••••${f.hint}. Leave blank to keep.` : ''
  if (f.source === 'env') return `From api/.env${f.hint ? ` ••••${f.hint}` : ''}. Type to replace.`
  return f.secret ? 'Paste here' : ''
}

async function remove(g: PaymentGatewayRow) {
  // With customers on it the API refuses and says why: no point asking first.
  if (g.live_subscriptions === 0 && !confirm(`Remove ${g.label}? Its keys saved here are deleted and it is switched off. You can add it again later.`)) return
  busy.value = `remove-${g.key}`
  try {
    const row = (await api<{ data: PaymentGatewayRow }>(`/api/v1/admin/payment-gateways/${g.key}`, { method: 'DELETE' })).data
    gateways.value = gateways.value.map(x => (x.key === row.key ? row : x))
    delete tests.value[g.key]
    toast.ok(`${g.label} removed`)
  } catch (e) {
    const err = toApiError(e)
    toast.bad(err.errors.gateway?.[0] ?? err.message)
  } finally { busy.value = null }
}

async function test(g: PaymentGatewayRow) {
  busy.value = `test-${g.key}`
  try {
    tests.value[g.key] = await api<{ ok: boolean, message: string }>(`/api/v1/admin/payment-gateways/${g.key}/test`, { method: 'POST' })
  } catch (e) {
    tests.value[g.key] = { ok: false, message: toApiError(e).message }
  } finally { busy.value = null }
}

const list = useAdminList<AdminGatewaySubscription | AdminGatewayInvoice>(
  () => (route.query.tab === 'invoices' ? '/api/v1/admin/gateway-invoices' : '/api/v1/admin/gateway-subscriptions'),
  ['gateway', 'status', 'tab'],
)
const subs = computed(() => list.rows.value as AdminGatewaySubscription[])
const invoices = computed(() => list.rows.value as AdminGatewayInvoice[])
const statuses = computed(() => (tab.value === 'invoices' ? ['open', 'paid', 'paid_late', 'void'] : ['pending', 'active', 'past_due', 'canceled', 'ended']))

const subColumns = [
  { key: 'customer', label: 'Customer / container' },
  { key: 'plan', label: 'Plan' },
  { key: 'gateway', label: 'Gateway' },
  { key: 'status', label: 'Status' },
  { key: 'period', label: 'Paid until', class: 'hidden md:table-cell' },
]
const invoiceColumns = [
  { key: 'number', label: 'Invoice' },
  { key: 'customer', label: 'Customer / container' },
  { key: 'amount', label: 'Amount' },
  { key: 'status', label: 'Status' },
  { key: 'paid', label: 'Paid', class: 'hidden md:table-cell' },
  { key: 'pdf', label: '', class: 'text-right' },
]
const tone: Record<string, string> = { active: 'text-ok', paid: 'text-ok', past_due: 'text-bad', open: 'text-warn', paid_late: 'text-bad', pending: 'text-muted' }
</script>

<template>
  <div>
    <AdminPageHeader title="Payment gateways" subtitle="Connect each way to pay with its own keys, then switch it on. Keys are stored encrypted and never shown again." />

    <div class="flex gap-1 rounded-xl border border-line bg-surface p-1 text-sm w-fit">
      <button v-for="t in [['gateways', 'Gateways'], ['subscriptions', 'Subscriptions'], ['invoices', 'Invoices']]" :key="t[0]"
        class="rounded-lg px-3 py-1.5 font-medium" :class="tab === t[0] ? 'bg-signal/10 text-signal' : 'text-muted hover:text-fg'" @click="setTab(t[0]!)">
        {{ t[1] }}
      </button>
    </div>

    <template v-if="tab === 'gateways'">
      <p v-if="loadError" class="mt-6 text-sm text-bad">{{ loadError }}</p>
      <div v-if="gateways.length" class="mt-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-muted">{{ shown.added.length }} of {{ gateways.length }} gateways added</p>
        <button v-if="shown.addable.length" class="btn-primary h-9 px-4 text-sm" data-testid="gateway-add" @click="openAdd">
          <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
          Add payment gateway
        </button>
      </div>
      <div v-if="gateways.length && !shown.added.length" class="card mt-4 p-8 text-center" data-testid="gateway-empty">
        <p class="font-display text-lg font-semibold">No payment gateways yet</p>
        <p class="mx-auto mt-1 max-w-md text-sm text-muted">Add one to take payments: pick it, paste its keys, then switch it on.</p>
        <button class="btn-primary mt-4 h-9 px-4 text-sm" @click="openAdd">Add payment gateway</button>
      </div>
      <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <section v-for="g in shown.added" :key="g.key" class="card flex flex-col p-5" :data-testid="`gateway-card-${g.key}`">
          <div class="flex items-start justify-between gap-3">
            <div>
              <h2 class="font-display text-lg font-semibold">{{ g.label }}</h2>
              <p class="mt-0.5 text-[13px] text-muted">{{ g.renews === 'auto' ? 'Renews automatically' : 'Invoice each period' }}</p>
            </div>
            <button role="switch" :aria-checked="g.enabled" :aria-label="`${g.label} ${g.enabled ? 'on' : 'off'}`"
              :disabled="busy === g.key || (!g.enabled && !g.configured)"
              :title="!g.configured ? 'Fill in the keys first' : undefined"
              class="relative h-6 w-11 shrink-0 rounded-full transition disabled:cursor-not-allowed disabled:opacity-50"
              :class="g.enabled ? 'bg-signal' : 'bg-line-2'" @click="toggle(g)">
              <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all" :class="g.enabled ? 'left-[22px]' : 'left-0.5'" />
            </button>
          </div>

          <div class="mt-4 flex flex-wrap gap-1.5 text-[11px] font-semibold">
            <span class="rounded-md bg-surface-2 px-2 py-0.5 ring-1 ring-line">{{ g.currency }}</span>
            <span class="rounded-md px-2 py-0.5 ring-1" :class="g.sandbox ? 'bg-warn/10 text-warn ring-warn/20' : 'bg-ok/10 text-ok ring-ok/20'">{{ g.sandbox ? 'Sandbox' : 'Live' }}</span>
            <span class="rounded-md bg-surface-2 px-2 py-0.5 ring-1 ring-line">{{ g.live_subscriptions }} live {{ g.live_subscriptions === 1 ? 'subscription' : 'subscriptions' }}</span>
          </div>

          <div class="mt-4 flex-1 text-[13px]">
            <p v-if="g.configured" class="flex items-center gap-1.5 text-ok"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM9 12l2 2 4-4" /></svg> All keys set</p>
            <template v-else>
              <p class="flex items-center gap-1.5 text-warn"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0ZM12 8v4M12 16h.01" /></svg> Missing: {{ g.missing.join(', ') }}</p>
            </template>
            <p v-if="g.switched_on && !g.configured" class="mt-2 text-xs text-muted">Switched on, but hidden from customers until the keys are set.</p>

          </div>

          <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-line pt-4">
            <button class="btn-ghost h-8 px-3 text-[13px]" :data-testid="`gateway-connect-${g.key}`" @click="openKeys(g)">
              <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 2l-2 2m-7.6 7.6a5.5 5.5 0 1 1-7.8 7.8 5.5 5.5 0 0 1 7.8-7.8Zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4" /></svg>
              {{ g.fields.some(f => f.set) ? 'Edit keys' : 'Connect' }}
            </button>
            <button class="btn-ghost h-8 px-3 text-[13px]" :disabled="busy === `test-${g.key}`" @click="test(g)">
              <svg v-if="busy === `test-${g.key}`" class="h-3.5 w-3.5 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8M21 3v5h-5" /></svg><svg v-else class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8Z" /></svg>
              Test connection
            </button>
            <button class="btn-ghost ml-auto h-8 px-3 text-[13px] text-bad/80 hover:text-bad" :data-testid="`gateway-remove-${g.key}`"
              :disabled="busy === `remove-${g.key}`" @click="remove(g)">
              Remove
            </button>
            <p v-if="tests[g.key]" class="w-full min-w-0 truncate text-xs" :class="tests[g.key]!.ok ? 'text-ok' : 'text-bad'" :title="tests[g.key]!.message">{{ tests[g.key]!.message }}</p>
          </div>
        </section>
      </div>
      <p class="mt-6 max-w-3xl text-[13px] text-muted">
        Card payments in USD go through Paddle or Stripe and renew on their own. bKash, SSLCommerz and EPS charge in taka:
        customers pay a month or a year up front and get an invoice 7 days before it ends. Turning a gateway off only stops new payments with it.
        Set taka prices on each plan under Plans &amp; pricing.
      </p>
    </template>

    <template v-else>
      <div class="mt-6 flex flex-wrap items-center gap-2">
        <select class="input w-auto min-w-40" :value="list.query.value.gateway ?? ''" aria-label="Gateway" @change="list.setQuery({ gateway: ($event.target as HTMLSelectElement).value || null })">
          <option value="">Any gateway</option>
          <option v-for="g in ['stripe', 'bkash', 'sslcommerz', 'eps']" :key="g" :value="g">{{ g }}</option>
        </select>
        <select class="input w-auto min-w-40" :value="list.query.value.status ?? ''" aria-label="Status" @change="list.setQuery({ status: ($event.target as HTMLSelectElement).value || null })">
          <option value="">Any status</option>
          <option v-for="s in statuses" :key="s" :value="s">{{ s.replace('_', ' ') }}</option>
        </select>
      </div>
      <p v-if="list.error.value" class="mt-6 text-sm text-bad">{{ list.error.value }}</p>

      <AdminTable v-if="tab === 'subscriptions'" class="mt-4" :columns="subColumns" :rows="subs" :meta="list.meta.value" :loading="list.loading.value"
        empty="No subscriptions through these gateways yet. Paddle subscriptions are under Subscriptions." @page="list.setPage">
        <template #cell-customer="{ row }">
          <NuxtLink :to="`/admin/customers/${row.workspace.id}`" class="font-medium hover:text-signal">{{ row.workspace.name }}</NuxtLink>
          <p class="text-xs text-muted">{{ row.container ? `${row.container.name}${row.container.deleted ? ' (deleted)' : ''}` : '—' }}</p>
        </template>
        <template #cell-plan="{ row }">{{ row.plan.name }} <span class="text-xs text-muted">{{ fmtMinor(row.amount_minor, row.currency) }} / {{ perPeriod(row.interval) }}</span></template>
        <template #cell-gateway="{ row }">{{ row.gateway }}</template>
        <template #cell-status="{ row }">
          <span :class="tone[row.status] ?? 'text-faint'">{{ row.status.replace('_', ' ') }}</span>
          <p v-if="row.cancel_at_period_end" class="text-xs text-warn">ends at period end</p>
          <p v-if="row.grace_ends_at" class="text-xs text-bad">grace until {{ fmtDate(row.grace_ends_at) }}</p>
        </template>
        <template #cell-period="{ row }">{{ fmtDate(row.current_period_end) }}</template>
      </AdminTable>

      <AdminTable v-else class="mt-4" :columns="invoiceColumns" :rows="invoices" :meta="list.meta.value" :loading="list.loading.value"
        empty="No invoices through these gateways yet. Paddle invoices are under Invoices." @page="list.setPage">
        <template #cell-number="{ row }"><span class="font-mono text-xs">{{ row.number }}</span><p class="text-xs text-muted">{{ row.plan.name }} · {{ periodLabel(row.interval).toLowerCase() }}</p></template>
        <template #cell-customer="{ row }">
          <NuxtLink :to="`/admin/customers/${row.workspace.id}`" class="font-medium hover:text-signal">{{ row.workspace.name }}</NuxtLink>
          <p class="text-xs text-muted">{{ row.container ? `${row.container.name}${row.container.deleted ? ' (deleted)' : ''}` : '—' }}</p>
        </template>
        <template #cell-amount="{ row }">{{ fmtMinor(row.amount_minor, row.currency) }}</template>
        <template #cell-status="{ row }">
          <span :class="tone[row.status] ?? 'text-faint'">{{ row.status === 'paid_late' ? 'paid late: refund' : row.status }}</span>
          <p v-if="row.status === 'open'" class="text-xs text-muted">due {{ fmtDate(row.due_at) }}</p>
        </template>
        <template #cell-paid="{ row }">
          <template v-if="row.paid_at">{{ fmtDate(row.paid_at) }}<p class="text-xs text-muted">{{ row.paid_gateway }} · <span class="font-mono">{{ row.reference }}</span></p></template>
          <span v-else class="text-faint">—</span>
        </template>
        <template #cell-pdf="{ row }">
          <a :href="`/api/v1/admin/gateway-invoices/${row.id}/pdf`" target="_blank" rel="noopener" class="text-xs text-signal hover:underline">PDF</a>
        </template>
      </AdminTable>
    </template>

    <UiModal v-model="dialog" :title="adding ? 'Add payment gateway' : `${current?.label ?? ''} keys`">
      <div class="space-y-4">
        <div v-if="adding">
          <label for="gw-type" class="label">Gateway</label>
          <select id="gw-type" class="input mt-1.5 w-full" :value="editing ?? ''" data-testid="gateway-type" @change="pickType(($event.target as HTMLSelectElement).value)">
            <option value="" disabled>Choose a gateway…</option>
            <option v-for="g in shown.addable" :key="g.key" :value="g.key">
              {{ g.label }} · {{ g.currency }} · {{ g.renews === 'auto' ? 'renews automatically' : 'invoice each period' }}
            </option>
          </select>
          <p v-if="!current" class="mt-1.5 text-xs text-muted">Its fields show once you pick it.</p>
        </div>
        <form v-if="current" class="space-y-3" :data-testid="`gateway-keys-${current.key}`" @submit.prevent="saveKeys(current)">
          <div v-for="f in current.fields" :key="f.name">
            <div class="flex items-center justify-between gap-2">
              <label :for="`${current.key}-${f.name}`" class="label">{{ f.label }}</label>
              <button v-if="f.secret && f.source === 'panel'" type="button" class="text-xs" :class="removing.includes(f.name) ? 'text-signal' : 'text-bad/80 hover:text-bad'" @click="toggleRemove(f.name)">
                {{ removing.includes(f.name) ? 'Undo' : 'Remove' }}
              </button>
            </div>
            <p v-if="removing.includes(f.name)" class="mt-1 text-xs text-bad">Removed on save{{ f.env ? `; ${f.env} in api/.env is used if set` : '' }}.</p>
            <input v-else :id="`${current.key}-${f.name}`" v-model="inputs[f.name]" :type="f.secret ? 'password' : 'text'" class="input mono mt-1 w-full text-xs"
              :placeholder="placeholder(f)" :autocomplete="f.secret ? 'new-password' : 'off'" spellcheck="false" :data-lpignore="f.secret ? 'true' : undefined">
          </div>

          <div v-if="current.sandbox_switch" class="flex flex-wrap items-center justify-between gap-2">
            <span class="label">Mode
              <span v-if="sandbox === null" class="ml-1 font-normal normal-case text-bad">back to the api/.env setting on save</span>
              <span v-else-if="current.sandbox_source === 'env' && sandbox === current.sandbox" class="ml-1 font-normal normal-case text-muted">from api/.env</span>
              <button v-else-if="current.sandbox_source === 'panel'" type="button" class="ml-1 font-normal normal-case text-signal hover:underline" @click="sandbox = null">use api/.env setting</button>
            </span>
            <div class="inline-flex rounded-full bg-surface p-0.5 text-xs ring-1 ring-line" role="radiogroup" :aria-label="`${current.label} mode`">
              <button v-for="m in ([true, false] as const)" :key="String(m)" type="button" role="radio" :aria-checked="sandbox === m"
                class="rounded-full px-3 py-1" :class="sandbox === m ? (m ? 'bg-warn/15 font-semibold text-warn' : 'bg-ok/15 font-semibold text-ok') : 'text-muted'" @click="sandbox = m">
                {{ m ? 'Sandbox' : 'Live' }}
              </button>
            </div>
          </div>

          <div v-if="current.webhook_url">
            <p class="label">Webhook URL</p>
            <p class="mt-0.5 text-xs text-muted">Paste this in {{ current.label }}'s dashboard{{ current.key === 'stripe' ? ' (events: checkout and subscription updates)' : '' }}, then copy its signing secret above.</p>
            <div class="mt-1 flex items-center gap-1 rounded-lg border border-line bg-ink-2 px-3 py-1.5">
              <span class="mono min-w-0 flex-1 truncate text-xs">{{ current.webhook_url }}</span>
              <UiCopy :value="current.webhook_url" />
            </div>
          </div>

          <p v-if="formError" class="text-xs text-bad">{{ formError }}</p>
          <div class="flex justify-end gap-2">
            <button type="button" class="btn-ghost h-8 px-3 text-[13px]" @click="dialog = false">Cancel</button>
            <button class="btn-primary h-8 px-3 text-[13px]" :disabled="busy === `keys-${current.key}`"><UiSpinner v-if="busy === `keys-${current.key}`" /> {{ adding ? `Add ${current.label}` : 'Save keys' }}</button>
          </div>
        </form>
      </div>
    </UiModal>
  </div>
</template>
