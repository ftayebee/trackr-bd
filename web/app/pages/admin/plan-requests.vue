<script setup lang="ts">
import type { AdminPlanRequest, PlanRequestStatus } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Plan requests · Admin · Trackr' })

const toast = useToast()
const list = useAdminList<AdminPlanRequest>('/api/v1/admin/plan-requests', ['status'])
const counts = ref<Record<PlanRequestStatus, number> | null>(null)
// useAdminList keeps only data and meta: read the per-status counts alongside.
async function loadCounts() {
  try { counts.value = (await api<{ counts: Record<PlanRequestStatus, number> }>('/api/v1/admin/plan-requests', { query: { per_page: 1 } })).counts } catch {}
}
onMounted(loadCounts)

const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})

const STATUSES: { key: PlanRequestStatus, label: string }[] = [
  { key: 'new', label: 'New' },
  { key: 'contacted', label: 'Contacted' },
  { key: 'won', label: 'Won' },
  { key: 'closed', label: 'Closed' },
]
const tone: Record<PlanRequestStatus, string> = {
  new: 'bg-signal/15 text-signal',
  contacted: 'bg-server/15 text-server',
  won: 'bg-ok/15 text-ok',
  closed: 'bg-surface-2 text-muted',
}

const open = ref<AdminPlanRequest | null>(null)
const note = ref('')
const busy = ref(false)
function show(r: AdminPlanRequest) {
  open.value = r
  note.value = r.admin_note ?? ''
}
async function update(r: AdminPlanRequest, body: Record<string, unknown>, done: string) {
  busy.value = true
  try {
    const res = await api<{ data: AdminPlanRequest }>(`/api/v1/admin/plan-requests/${r.id}`, { method: 'PATCH', body })
    Object.assign(r, res.data)
    toast.ok(done)
    loadCounts()
  } catch (e) { toast.bad(toApiError(e).message) } finally { busy.value = false }
}
async function remove(r: AdminPlanRequest) {
  if (!confirm(`Delete the request from ${r.name}? This cannot be undone.`)) return
  try {
    await api(`/api/v1/admin/plan-requests/${r.id}`, { method: 'DELETE' })
    open.value = null
    toast.ok('Request deleted')
    list.reload()
    loadCounts()
  } catch (e) { toast.bad(toApiError(e).message) }
}

const offerOpen = ref(false)
const inviteOpen = ref(false)
function offered() {
  list.reload()
  loadCounts()
  open.value = null
}

const columns = [
  { key: 'who', label: 'From' },
  { key: 'need', label: 'Needs', class: 'hidden md:table-cell' },
  { key: 'workspace', label: 'Account', class: 'hidden lg:table-cell' },
  { key: 'status', label: 'Status' },
  { key: 'created_at', label: 'Received', class: 'hidden sm:table-cell' },
]
</script>

<template>
  <div>
    <AdminPageHeader title="Plan requests" subtitle="Custom plan requests from the pricing page. Agree a plan, then offer it to the customer: it shows only in their plan picker." />

    <div class="mt-6 flex flex-wrap items-center gap-2">
      <input v-model="search" type="search" class="input w-full sm:w-72" placeholder="Name, email, company or site" aria-label="Search plan requests">
      <button class="btn-ghost" :class="!list.query.value.status ? 'ring-1 ring-signal/50 text-fg' : ''" @click="list.setQuery({ status: null })">All</button>
      <button
        v-for="s in STATUSES" :key="s.key" class="btn-ghost"
        :class="list.query.value.status === s.key ? 'ring-1 ring-signal/50 text-fg' : ''"
        @click="list.setQuery({ status: s.key })"
      >
        {{ s.label }}<span v-if="counts" class="mono ml-1.5 text-[11px] text-muted">{{ counts[s.key] }}</span>
      </button>
    </div>

    <p v-if="list.error.value" class="mt-6 text-sm text-bad">{{ list.error.value }}</p>
    <AdminTable
      class="mt-4" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value"
      empty="No plan requests yet. They arrive from the form on /pricing." @page="list.setPage"
    >
      <template #cell-who="{ row }">
        <button class="text-left" @click.stop="show(row)">
          <span class="block font-medium text-fg hover:text-signal">{{ row.name }}<span v-if="row.company" class="font-normal text-muted"> · {{ row.company }}</span></span>
          <span class="block text-xs text-muted">{{ row.email }}</span>
        </button>
      </template>
      <template #cell-need="{ row }">
        <span class="mono text-xs">{{ row.monthly_requests ? `${fmtNumber(row.monthly_requests)} req/mo` : '—' }}</span>
        <span v-if="row.domains" class="mono block text-xs text-muted">{{ row.domains }} domains</span>
      </template>
      <template #cell-workspace="{ row }">
        <NuxtLink v-if="row.workspace" :to="`/admin/customers/${row.workspace.id}`" class="hover:text-signal" @click.stop>{{ row.workspace.name }}</NuxtLink>
        <span v-else class="text-xs text-muted">No account yet</span>
      </template>
      <template #cell-status="{ row }">
        <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold capitalize" :class="tone[row.status as PlanRequestStatus]">{{ row.status }}</span>
        <span v-if="row.plan" class="mt-0.5 block text-xs text-muted">{{ row.plan.name }}</span>
      </template>
      <template #cell-created_at="{ row }">{{ timeAgo(row.created_at) }}</template>
    </AdminTable>

    <UiModal :model-value="!!open" :title="open ? `Request from ${open.name}` : ''" wide @update:model-value="v => { if (!v) open = null }">
      <div v-if="open" class="space-y-5 text-sm">
        <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
          <div><dt class="label">Email</dt><dd class="mt-0.5"><a :href="`mailto:${open.email}`" class="text-signal hover:underline">{{ open.email }}</a></dd></div>
          <div><dt class="label">Phone</dt><dd class="mt-0.5">{{ open.phone || '—' }}</dd></div>
          <div><dt class="label">Company</dt><dd class="mt-0.5">{{ open.company || '—' }}</dd></div>
          <div><dt class="label">Website</dt><dd class="mt-0.5 break-all">{{ open.website || '—' }}</dd></div>
          <div><dt class="label">Requests / month</dt><dd class="mono mt-0.5">{{ open.monthly_requests ? fmtNumber(open.monthly_requests) : 'Not sure' }}</dd></div>
          <div><dt class="label">Custom domains</dt><dd class="mono mt-0.5">{{ open.domains ?? '—' }}</dd></div>
          <div class="sm:col-span-2">
            <dt class="label">Account</dt>
            <dd class="mt-0.5">
              <NuxtLink v-if="open.workspace" :to="`/admin/customers/${open.workspace.id}`" class="text-signal hover:underline">{{ open.workspace.name }}</NuxtLink>
              <span v-else class="text-muted">No Trackr account with this email yet. Ask them to sign up, then offer the plan.</span>
            </dd>
          </div>
        </dl>
        <div>
          <p class="label">Message</p>
          <p class="mt-1 whitespace-pre-line rounded-xl bg-surface-2 p-4 leading-relaxed">{{ open.message }}</p>
        </div>
        <div>
          <label for="req-note" class="label">Internal note</label>
          <textarea id="req-note" v-model="note" rows="3" class="input mt-1.5 w-full" placeholder="Only admins see this" />
          <button class="btn-ghost mt-2" :disabled="busy || note === (open.admin_note ?? '')" @click="update(open, { admin_note: note || null }, 'Note saved')">Save note</button>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5">
          <div class="flex flex-wrap items-center gap-2">
            <label for="req-status" class="label">Status</label>
            <select id="req-status" :value="open.status" class="input py-1.5" :disabled="busy" @change="update(open!, { status: ($event.target as HTMLSelectElement).value }, 'Status updated')">
              <option v-for="s in STATUSES" :key="s.key" :value="s.key">{{ s.label }}</option>
            </select>
          </div>
          <div class="flex flex-wrap gap-2">
            <button class="btn-ghost text-bad" @click="remove(open)">Delete</button>
            <template v-if="open.user">
              <button class="btn-primary" @click="offerOpen = true">Offer a plan</button>
            </template>
            <template v-else>
              <button class="btn-ghost" @click="offerOpen = true">Offer to an account</button>
              <button class="btn-primary" data-testid="request-invite" @click="inviteOpen = true">Invite with a plan</button>
            </template>
          </div>
        </div>
      </div>
    </UiModal>

    <AdminOfferPlanModal
      v-if="open" v-model="offerOpen" :plan-request-id="open.id" :search="open.email"
      :customer="open.workspace ? { id: open.workspace.id, name: open.workspace.name, email: open.email } : null"
      @offered="offered"
    />
    <AdminInviteCustomerModal
      v-if="open" v-model="inviteOpen" :plan-request-id="open.id"
      :prefill="{ name: open.name, email: open.email, company: open.company }"
      @invited="offered"
    />
  </div>
</template>
