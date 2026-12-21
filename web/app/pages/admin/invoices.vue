<script setup lang="ts">
import type { AdminCustomer, AdminPlan } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Invoices · Admin · Trackr' })

const toast = useToast()
const route = useRoute()
const paddle = computed(() => route.query.source === 'paddle')
const table = ref<{ reload: () => Promise<void> } | null>(null)
const open = ref(false)
const busy = ref(false)
const errors = ref<Record<string, string[]>>({})
const result = ref<{ transaction_id: string | null, checkout_url: string | null, invoice?: { id: number, number: string } } | null>(null)
const plans = ref<AdminPlan[]>([])
const customerSearch = ref('')
const customers = ref<AdminCustomer[]>([])
const customer = ref<AdminCustomer | null>(null)
const form = reactive({
  kind: 'one_off' as 'one_off' | 'container_plan',
  billing_email: '',
  due_days: 14,
  country_code: '',
  items: [{ description: '', amount: '', quantity: 1 }],
  container_id: '',
  plan: 'pro',
  interval: 'month' as 'month' | 'year',
})

let timer: ReturnType<typeof setTimeout> | undefined
watch(customerSearch, (v) => {
  clearTimeout(timer)
  timer = setTimeout(async () => {
    customers.value = v.trim().length < 2 ? [] : (await api<{ data: AdminCustomer[] }>('/api/v1/admin/customers', { query: { q: v.trim() } })).data
  }, 250)
})
async function pickCustomer(c: AdminCustomer) {
  customer.value = (await api<{ data: AdminCustomer }>(`/api/v1/admin/customers/${c.id}`)).data
  customers.value = []
  customerSearch.value = c.name
  form.billing_email ||= customer.value.billing?.email ?? customer.value.owner?.email ?? ''
  form.country_code = customer.value.billing_country ?? ''
}

async function startNew() {
  result.value = null
  errors.value = {}
  if (!plans.value.length) plans.value = (await api<{ data: AdminPlan[] }>('/api/v1/admin/plans')).data.filter(p => !p.retired && p.code !== 'free')
  open.value = true
}

async function submit() {
  if (!customer.value) { errors.value = { workspace_id: ['Choose a customer.'] }; return }
  busy.value = true
  errors.value = {}
  const body = form.kind === 'one_off'
    ? { kind: 'one_off', workspace_id: customer.value.id, billing_email: form.billing_email, due_days: form.due_days, country_code: form.country_code || null, items: form.items.map(i => ({ description: i.description, amount_cents: Math.round(Number(i.amount) * 100), quantity: i.quantity })) }
    : { kind: 'container_plan', workspace_id: customer.value.id, billing_email: form.billing_email, due_days: form.due_days, country_code: form.country_code || null, container_id: form.container_id, plan: form.plan, interval: form.interval }
  try {
    result.value = await api<NonNullable<typeof result.value>>('/api/v1/admin/invoices/manual', { method: 'POST', body })
    toast.ok(result.value.invoice ? `Invoice ${result.value.invoice.number} created and emailed to the customer` : 'Invoice created; Paddle emails it to the client')
    table.value?.reload()
  } catch (e) {
    const err = toApiError(e)
    errors.value = err.errors
    if (!Object.keys(err.errors).length) toast.bad(err.message)
  } finally { busy.value = false }
}
const err = (k: string) => errors.value[k]
</script>

<template>
  <div>
    <AdminPageHeader title="Invoices" :subtitle="paddle ? 'Every Paddle transaction: card payments, invoiced plans and manual invoices.' : 'Taka invoices: paid through EPS, bKash or SSLCommerz, paid by hand, or still open.'">
      <template #actions><button class="btn-primary" @click="startNew">New invoice</button></template>
    </AdminPageHeader>

    <AdminBillingSource />

    <AdminInvoiceTable v-if="paddle" ref="table" class="mt-6" show-filters />
    <AdminGatewayInvoiceTable v-else ref="table" class="mt-6" show-filters />

    <UiModal v-model="open" title="New invoice" wide>
      <div v-if="result" class="space-y-4">
        <p v-if="result.invoice" class="text-sm">
          Invoice <span class="mono">{{ result.invoice.number }}</span> is issued in taka and emailed to the customer's billing contacts with the PDF. They pay it from their Billing page; the plan starts once it's paid.
          <a :href="`/api/v1/admin/gateway-invoices/${result.invoice.id}/pdf`" target="_blank" rel="noopener" class="text-signal hover:underline">Open PDF</a>
        </p>
        <p v-else class="text-sm">Invoice <span class="mono">{{ result.transaction_id }}</span> is issued. Paddle emails it to {{ form.billing_email }}.</p>
        <div v-if="result.checkout_url">
          <p class="label">Payment link</p>
          <div class="mt-1.5 flex items-center gap-1 rounded-lg border border-line bg-ink-2 px-3 py-2">
            <span class="mono min-w-0 flex-1 truncate text-xs">{{ result.checkout_url }}</span>
            <UiCopy :value="result.checkout_url" />
          </div>
        </div>
        <p v-else class="text-xs text-warn">No payment link came back: set a default payment link in Paddle (Checkout settings).</p>
        <div class="flex justify-end"><button class="btn-primary" @click="open = false">Done</button></div>
      </div>

      <form v-else class="space-y-4" @submit.prevent="submit">
        <div class="grid gap-2 sm:grid-cols-2">
          <label class="flex cursor-pointer items-start gap-2 rounded-lg border p-3 text-sm" :class="form.kind === 'one_off' ? 'border-signal' : 'border-line'">
            <input v-model="form.kind" type="radio" value="one_off" class="mt-1">
            <span><span class="font-medium">One-off charge</span><br><span class="text-xs text-muted">Custom lines, one invoice. No plan changes.</span></span>
          </label>
          <label class="flex cursor-pointer items-start gap-2 rounded-lg border p-3 text-sm" :class="form.kind === 'container_plan' ? 'border-signal' : 'border-line'">
            <input v-model="form.kind" type="radio" value="container_plan" class="mt-1">
            <span><span class="font-medium">Invoiced plan for a container</span><br><span class="text-xs text-muted">Once paid, the client is invoiced every period and the container gets the plan.</span></span>
          </label>
        </div>

        <UiField id="inv-customer" label="Customer" :error="err('workspace_id')">
          <div class="relative mt-1.5">
            <input id="inv-customer" v-model="customerSearch" class="input w-full" placeholder="Search by name, owner email or domain" autocomplete="off">
            <ul v-if="customers.length" class="absolute z-10 mt-1 max-h-56 w-full overflow-auto rounded-lg border border-line bg-ink-2 text-sm shadow-lg">
              <li v-for="c in customers" :key="c.id"><button type="button" class="w-full px-3 py-2 text-left hover:bg-surface" @click="pickCustomer(c)">{{ c.name }} <span class="text-xs text-muted">{{ c.owner?.email }}</span></button></li>
            </ul>
          </div>
        </UiField>

        <div class="grid gap-4 sm:grid-cols-2">
          <UiField id="inv-email" label="Client billing email" hint="Paddle sends the invoice here." :error="err('billing_email')">
            <input id="inv-email" v-model="form.billing_email" type="email" class="input mt-1.5 w-full" required>
          </UiField>
          <UiField id="inv-due" label="Payment terms" :error="err('due_days')">
            <select id="inv-due" v-model.number="form.due_days" class="input mt-1.5 w-full">
              <option :value="7">Net 7</option><option :value="14">Net 14</option><option :value="30">Net 30</option>
            </select>
          </UiField>
          <UiField id="inv-country" label="Client country" hint="Two letters, e.g. BD. Paddle needs it to bill; tax depends on it." :error="err('country_code')">
            <input id="inv-country" v-model="form.country_code" class="input mt-1.5 w-full uppercase" maxlength="2" pattern="[A-Za-z]{2}" autocomplete="country" :placeholder="customer?.billing_country ?? 'BD'">
          </UiField>
        </div>

        <template v-if="form.kind === 'one_off'">
          <div v-for="(line, i) in form.items" :key="i" class="grid grid-cols-[1fr_120px_80px_auto] items-end gap-2">
            <UiField :id="`line-d-${i}`" :label="i === 0 ? 'Description' : ''" :error="err(`items.${i}.description`)"><input :id="`line-d-${i}`" v-model="line.description" class="input mt-1.5 w-full" required></UiField>
            <UiField :id="`line-a-${i}`" :label="i === 0 ? 'Amount (USD)' : ''" :error="err(`items.${i}.amount_cents`)"><input :id="`line-a-${i}`" v-model="line.amount" inputmode="decimal" class="input mt-1.5 w-full" required></UiField>
            <UiField :id="`line-q-${i}`" :label="i === 0 ? 'Qty' : ''"><input :id="`line-q-${i}`" v-model.number="line.quantity" type="number" min="1" class="input mt-1.5 w-full"></UiField>
            <button type="button" class="btn-ghost mb-0.5 px-2" :disabled="form.items.length === 1" aria-label="Remove line" @click="form.items.splice(i, 1)">×</button>
          </div>
          <button type="button" class="btn-ghost text-xs" @click="form.items.push({ description: '', amount: '', quantity: 1 })">+ Add line</button>
          <p v-if="err('items')" class="text-xs text-bad">{{ err('items')![0] }}</p>
        </template>

        <div v-else class="grid gap-4 sm:grid-cols-3">
          <UiField id="inv-container" label="Container" :error="err('container_id')">
            <select id="inv-container" v-model="form.container_id" class="input mt-1.5 w-full" required>
              <option value="" disabled>{{ customer ? 'Choose…' : 'Pick a customer first' }}</option>
              <option v-for="c in customer?.containers ?? []" :key="c.id" :value="c.id">{{ c.name }} ({{ c.public_id }})</option>
            </select>
          </UiField>
          <UiField id="inv-plan" label="Plan" :error="err('plan')">
            <select id="inv-plan" v-model="form.plan" class="input mt-1.5 w-full">
              <option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option>
            </select>
          </UiField>
          <UiField id="inv-interval" label="Every" :error="err('interval')">
            <select id="inv-interval" v-model="form.interval" class="input mt-1.5 w-full">
              <option value="month">Month</option><option value="year">Year</option>
            </select>
          </UiField>
        </div>

        <div class="flex justify-end gap-2">
          <button type="button" class="btn-ghost" @click="open = false">Cancel</button>
          <button class="btn-primary" :disabled="busy">Create and send invoice</button>
        </div>
      </form>
    </UiModal>
  </div>
</template>
