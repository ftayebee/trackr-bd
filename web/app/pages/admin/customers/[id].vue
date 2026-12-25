<script setup lang="ts">
import type { AdminCustomer, AuditEntry } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })

const route = useRoute()
const router = useRouter()
const toast = useToast()
const customer = ref<AdminCustomer | null>(null)
const error = ref('')
const busy = ref(false)
const suspendOpen = ref(false)
const deleteOpen = ref(route.query.delete === '1')
const removeOwner = ref(true)
watch(deleteOpen, (v) => {
  if (v) removeOwner.value = true
  else if (route.query.delete) router.replace({ query: { ...route.query, delete: undefined } }) // a reload must not reopen it
})
const edit = reactive({ name: '', owner_id: 0, billing_country: '' })
const editErrors = ref<Record<string, string[]>>({})

const base = computed(() => `/api/v1/admin/customers/${route.params.id}`)
useSeoMeta({ title: () => `${customer.value?.name ?? 'Customer'} · Admin · Trackr` })

const tabs = ['overview', 'members', 'containers', 'domains', 'subscriptions', 'invoices', 'activity'] as const
type Tab = typeof tabs[number]
const tab = computed<Tab>({
  get: () => (tabs as readonly string[]).includes(String(route.query.tab)) ? route.query.tab as Tab : 'overview',
  set: (t) => router.replace({ query: { ...route.query, tab: t === 'overview' ? undefined : t } }),
})

function set(c: AdminCustomer) {
  customer.value = c
  edit.name = c.name
  edit.owner_id = c.owner?.id ?? 0
  edit.billing_country = c.billing_country ?? ''
}
async function load() {
  try { set((await api<{ data: AdminCustomer }>(base.value)).data) } catch (e) { error.value = toApiError(e).message }
}
onMounted(load)

async function save() {
  editErrors.value = {}
  busy.value = true
  try {
    set((await api<{ data: AdminCustomer }>(base.value, {
      method: 'PATCH',
      body: { name: edit.name, owner_id: edit.owner_id, billing_country: edit.billing_country || null },
    })).data)
    toast.ok('Saved')
  } catch (e) { editErrors.value = toApiError(e).errors } finally { busy.value = false }
}
async function post(path: string, body: Record<string, any> | null, done: string) {
  busy.value = true
  try {
    set((await api<{ data: AdminCustomer }>(`${base.value}${path}`, { method: 'POST', body })).data)
    toast.ok(done)
    return true
  } catch (e) {
    const err = toApiError(e)
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
    return false
  } finally { busy.value = false }
}
async function suspend(reason: string) {
  if (await post('/suspend', { reason }, 'Customer suspended')) suspendOpen.value = false
}
async function unsuspend() {
  if (confirm('Unsuspend this customer? Their containers go back to how they were and redeploy.')) await post('/unsuspend', null, 'Customer unsuspended')
}
async function remove() {
  busy.value = true
  try {
    const remove_owner = removeOwner.value && !!customer.value?.owner?.removable
    await api(base.value, { method: 'DELETE', body: { remove_owner } })
    toast.ok(remove_owner ? 'Customer and login deleted. The email can register again.' : 'Customer deleted')
    navigateTo('/admin/customers')
  } catch (e) { toast.bad(toApiError(e).message) } finally { busy.value = false }
}

// Activity tab
const activity = ref<AuditEntry[] | null>(null)
watch(tab, async (t) => {
  if (t !== 'activity' || activity.value) return
  activity.value = (await api<{ data: AuditEntry[] }>(`${base.value}/activity`)).data
}, { immediate: true })
</script>

<template>
  <div>
    <NuxtLink to="/admin/customers" class="text-sm text-muted hover:text-fg">← Customers</NuxtLink>
    <p v-if="error" class="mt-6 text-sm text-bad">{{ error }}</p>
    <div v-else-if="!customer" class="card mt-6 h-48 animate-pulse" />
    <template v-else>
      <AdminPageHeader class="mt-3" :title="customer.name" :subtitle="customer.owner?.email" eyebrow="Customer">
        <template #actions>
          <button v-if="customer.suspended" class="btn-primary" :disabled="busy" @click="unsuspend">Unsuspend</button>
          <button v-else class="btn-danger" :disabled="busy" @click="suspendOpen = true">Suspend</button>
          <button class="btn-ghost text-bad" :disabled="busy" @click="deleteOpen = true">Delete</button>
        </template>
      </AdminPageHeader>

      <p v-if="customer.suspended" class="mt-6 rounded-lg bg-bad/10 px-4 py-3 text-sm text-bad">
        Suspended {{ fmtDate(customer.suspended_at) }}: {{ customer.suspended_reason }}
      </p>

      <nav class="mt-6 flex gap-1 relative overflow-x-auto border-b border-line" aria-label="Customer sections">
        <button
          v-for="t in tabs" :key="t" class="-mb-px whitespace-nowrap border-b-2 px-3 py-2 text-sm capitalize transition"
          :class="tab === t ? 'border-signal text-fg' : 'border-transparent text-muted hover:text-fg'" @click="tab = t"
        >{{ t }}</button>
      </nav>

      <AdminAccountCard v-if="tab === 'overview' && customer.owner" :owner="customer.owner" @changed="load" />
      <AdminAccountPlan v-if="tab === 'overview'" :customer="customer" @updated="(c) => { customer = c }" />
      <section v-if="tab === 'overview'" class="card mt-6 p-6">
        <form class="grid gap-4 sm:grid-cols-3" @submit.prevent="save">
          <UiField id="c-name" label="Name" :error="editErrors.name"><input id="c-name" v-model="edit.name" class="input mt-1.5 w-full"></UiField>
          <UiField id="c-owner" label="Owner" :error="editErrors.owner_id" hint="Must already be a member. The old owner becomes an admin.">
            <select id="c-owner" v-model.number="edit.owner_id" class="input mt-1.5 w-full">
              <option v-for="m in customer.members" :key="m.id" :value="m.id">{{ m.name }} ({{ m.email }})</option>
            </select>
          </UiField>
          <UiField id="c-country" label="Billing country" :error="editErrors.billing_country" hint="Two-letter code, for example BD.">
            <input id="c-country" v-model="edit.billing_country" maxlength="2" class="input mt-1.5 w-full uppercase">
          </UiField>
          <div class="sm:col-span-3"><button class="btn-ghost" :disabled="busy">Save</button></div>
        </form>
        <dl class="mt-6 grid gap-3 border-t border-line pt-5 text-sm sm:grid-cols-3">
          <div><dt class="text-muted">Customer since</dt><dd>{{ fmtDate(customer.created_at) }}</dd></div>
          <div><dt class="text-muted">Containers</dt><dd>{{ customer.containers?.length ?? 0 }}</dd></div>
          <div><dt class="text-muted">Billing</dt><dd>{{ customer.billing ? customer.billing.email : 'No billing account yet' }}</dd></div>
        </dl>
      </section>

      <section v-else-if="tab === 'members'" class="card mt-6 overflow-hidden">
        <table class="w-full text-left text-sm">
          <thead class="th-label border-b border-line bg-surface-2/70 text-left"><tr><th class="px-4 py-3">Name</th><th class="px-4 py-3">Role</th><th class="px-4 py-3">2FA</th></tr></thead>
          <tbody>
            <tr v-for="m in customer.members" :key="m.id" class="border-b border-line/60 last:border-0">
              <td class="px-4 py-3"><NuxtLink :to="`/admin/users/${m.id}`" class="hover:text-signal">{{ m.name }}</NuxtLink><p class="text-xs text-muted">{{ m.email }}</p></td>
              <td class="px-4 py-3 capitalize">{{ m.role }}</td>
              <td class="px-4 py-3" :class="m.two_factor_enabled ? 'text-ok' : 'text-faint'">{{ m.two_factor_enabled ? 'On' : 'Off' }}</td>
            </tr>
          </tbody>
        </table>
      </section>

      <section v-else-if="tab === 'containers'" class="card mt-6 overflow-hidden">
        <p v-if="!customer.containers?.length" class="p-6 text-sm text-muted">No containers.</p>
        <table v-else class="w-full text-left text-sm">
          <thead class="th-label border-b border-line bg-surface-2/70 text-left"><tr><th class="px-4 py-3">Container</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Plan</th><th class="px-4 py-3">Requests this period</th></tr></thead>
          <tbody>
            <tr v-for="c in customer.containers" :key="c.id" class="cursor-pointer border-b border-line/60 last:border-0 hover:bg-surface-2" @click="navigateTo(`/admin/containers/${c.id}`)">
              <td class="px-4 py-3"><p class="font-medium">{{ c.name }}</p><p class="mono text-xs text-muted">{{ c.public_id }} · {{ c.region.code }}</p></td>
              <td class="px-4 py-3"><UiStatusBadge :status="c.status" /></td>
              <td class="px-4 py-3">{{ c.plan.name }}</td>
              <td class="px-4 py-3">{{ fmtNumber(c.usage?.container_requests ?? c.period_requests) }}</td>
            </tr>
          </tbody>
        </table>
      </section>

      <section v-else-if="tab === 'domains'" class="card mt-6 overflow-hidden">
        <table class="w-full text-left text-sm">
          <thead class="th-label border-b border-line bg-surface-2/70 text-left"><tr><th class="px-4 py-3">Host</th><th class="px-4 py-3">Kind</th><th class="px-4 py-3">Status</th></tr></thead>
          <tbody>
            <tr v-for="d in customer.domains" :key="d.id" class="border-b border-line/60 last:border-0">
              <td class="mono px-4 py-3 text-xs">{{ d.host }}</td>
              <td class="px-4 py-3 capitalize text-muted">{{ d.kind }}</td>
              <td class="px-4 py-3"><UiStatusBadge :status="d.status" /></td>
            </tr>
          </tbody>
        </table>
      </section>

      <div v-else-if="tab === 'subscriptions'" class="mt-6 space-y-6">
      <section>
        <h2 class="mb-3 font-display text-lg font-semibold">Taka subscriptions</h2>
        <AdminGatewaySubscriptionTable :workspace="customer.id" />
      </section>
      <section class="card overflow-hidden">
        <h2 class="border-b border-line px-6 py-4 font-display text-lg font-semibold">Paddle subscriptions</h2>
        <p v-if="customer.billing" class="border-b border-line px-6 py-3 text-xs text-muted">
          Billed to <span class="text-fg">{{ customer.billing.email }}</span>
          <template v-if="customer.billing.paddle_customer_id"> · Paddle customer <span class="mono">{{ customer.billing.paddle_customer_id }}</span></template>
          · MRR {{ fmtMoney(customer.mrr_cents ?? 0) }}
        </p>
        <p v-if="!customer.subscriptions?.length" class="p-6 text-sm text-muted">No Paddle subscriptions.</p>
        <ul v-else class="divide-y divide-line/60 text-sm">
          <li v-for="(s, i) in customer.subscriptions" :key="s.id" class="flex flex-wrap items-center justify-between gap-3 px-6 py-4">
            <div>
              <p class="font-medium">{{ s.container?.name ?? 'Unknown container' }}<span v-if="s.container?.deleted" class="text-faint"> (deleted)</span> · {{ s.plan?.name ?? '—' }} <span v-if="s.interval" class="text-xs text-muted">{{ periodLabel(s.interval).toLowerCase() }}</span></p>
              <p class="text-xs text-muted">
                {{ s.status.replace('_', ' ') }}
                <template v-if="s.next_billed_at"> · next bill {{ fmtDate(s.next_billed_at) }} ({{ fmtMoney(s.amount_cents) }})</template>
                <template v-if="s.ends_at && s.status !== 'canceled'"> · ends {{ fmtDate(s.ends_at) }}</template>
                <template v-if="s.scheduled"> · moving to {{ s.scheduled.plan.name }} {{ fmtDate(s.scheduled.at) }}</template>
              </p>
            </div>
            <AdminSubscriptionActions :sub="s" @updated="(u) => customer!.subscriptions!.splice(i, 1, u)" />
          </li>
        </ul>
      </section>
      </div>
      <section v-else-if="tab === 'invoices'" class="mt-6 space-y-6">
        <AdminGatewayInvoiceList :workspace="customer.id" />
        <AdminInvoiceTable :workspace="customer.id" />
      </section>

      <section v-else-if="tab === 'activity'" class="card mt-6 p-6">
        <div v-if="!activity" class="h-24 animate-pulse" />
        <p v-else-if="!activity.length" class="text-sm text-muted">Nothing yet.</p>
        <ol v-else class="space-y-2 text-sm">
          <li v-for="e in activity" :key="e.id" class="flex flex-wrap gap-x-2">
            <span class="font-medium">{{ e.actor?.name ?? 'System' }}</span>
            <span class="mono text-xs text-muted">{{ e.action }}</span>
            <span v-if="e.properties?.via === 'admin'" class="text-[10px] uppercase text-warn">admin</span>
            <span class="ml-auto text-xs text-faint">{{ timeAgo(e.created_at) }}</span>
          </li>
        </ol>
      </section>
    </template>

    <AdminReasonModal v-model="suspendOpen" title="Suspend customer" confirm-label="Suspend" danger require-reason :busy="busy"
      description="Stops every container in this workspace and turns off changes. Members still see their dashboard with your reason." @confirm="suspend" />
    <AdminReasonModal v-model="deleteOpen" title="Delete customer" confirm-label="Delete customer" danger :busy="busy"
      description="Deletes the workspace and all its containers and domains. Their sGTM stops at once. This cannot be undone from the dashboard." @confirm="remove">
      <label v-if="customer?.owner?.removable" class="mb-4 flex items-start gap-2.5 text-sm">
        <input v-model="removeOwner" type="checkbox" class="mt-0.5">
        <span>Also delete the login for <span class="font-medium">{{ customer.owner.email }}</span>, so this email can register again.</span>
      </label>
      <p v-else-if="customer?.owner" class="mb-4 text-xs text-muted">The owner's login stays: they have another workspace or are an admin.</p>
    </AdminReasonModal>
  </div>
</template>
