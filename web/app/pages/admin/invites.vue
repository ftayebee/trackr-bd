<script setup lang="ts">
import type { AdminCustomerInvite } from '~/utils/admin-types'
import type { BillingPeriod } from '~/utils/billing-periods'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Invitations · Admin · Trackr' })

const route = useRoute()
const toast = useToast()
const list = useAdminList<AdminCustomerInvite>('/api/v1/admin/customer-invites')
const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})

// ?new=1 opens the form straight away (the Customers page links here).
const inviting = ref(route.query.new === '1')

const columns = [
  { key: 'customer', label: 'Customer' },
  { key: 'plan', label: 'Plan' },
  { key: 'invoice', label: 'Invoice' },
  { key: 'status', label: 'Account' },
  { key: 'sent_at', label: 'Sent', class: 'hidden md:table-cell' },
  { key: 'actions', label: '', class: 'w-28 text-right' },
]
const tone: Record<AdminCustomerInvite['status'], string> = {
  pending: 'bg-signal/15 text-signal',
  accepted: 'bg-ok/15 text-ok',
  expired: 'bg-warn/15 text-warn',
}
const label: Record<AdminCustomerInvite['status'], string> = { pending: 'Not set up yet', accepted: 'Set up', expired: 'Link expired' }
const invoiceTone = (s: string) => (s === 'paid' ? 'text-ok' : s === 'open' ? 'text-fg' : 'text-muted')

const busy = ref<string | null>(null)
async function resend(i: AdminCustomerInvite) {
  busy.value = i.id
  try {
    await api(`/api/v1/admin/customer-invites/${i.id}/resend`, { method: 'POST' })
    toast.ok(`New link and invoice sent to ${i.user?.email}`)
    await list.reload()
  } catch (e) {
    const err = toApiError(e)
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
  } finally { busy.value = null }
}
</script>

<template>
  <div>
    <AdminPageHeader title="Invitations" subtitle="New customers you invited on a plan, with the invoice that went with each invitation.">
      <template #actions>
        <button class="btn-primary" data-testid="invite-customer" @click="inviting = true">Invite customer</button>
      </template>
    </AdminPageHeader>

    <input v-model="search" type="search" class="input w-full sm:w-96" placeholder="Name or email" aria-label="Search invitations">

    <p v-if="list.error.value" class="mt-6 text-sm text-bad">{{ list.error.value }}</p>
    <AdminTable class="mt-4" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value" empty="No invitations yet." @page="list.setPage">
      <template #cell-customer="{ row }">
        <NuxtLink v-if="row.workspace" :to="`/admin/customers/${row.workspace.id}`" class="font-medium hover:text-signal">{{ row.user?.name }}</NuxtLink>
        <p class="text-xs text-muted">{{ row.user?.email }}<span v-if="row.workspace"> · {{ row.workspace.name }}</span></p>
      </template>
      <template #cell-plan="{ row }">
        <p>{{ row.plan?.name ?? '—' }}</p>
        <p class="text-xs text-muted">{{ periodLabel(row.interval as BillingPeriod) }}</p>
      </template>
      <template #cell-invoice="{ row }">
        <template v-if="row.invoice">
          <a :href="`/api/v1/admin/gateway-invoices/${row.invoice.id}/pdf`" target="_blank" rel="noopener" class="hover:text-signal">{{ row.invoice.number }}</a>
          <p class="text-xs" :class="invoiceTone(row.invoice.status)">{{ fmtMoney(row.invoice.amount_minor, row.invoice.currency) }} · {{ row.invoice.status }}</p>
        </template>
        <span v-else class="text-muted">—</span>
      </template>
      <template #cell-status="{ row }">
        <span class="rounded-full px-2 py-0.5 text-xs" :class="tone[row.status as AdminCustomerInvite['status']]">{{ label[row.status as AdminCustomerInvite['status']] }}</span>
      </template>
      <template #cell-sent_at="{ row }">
        <span class="text-muted">{{ fmtDate(row.sent_at) }}</span>
      </template>
      <template #cell-actions="{ row }">
        <button v-if="row.status !== 'accepted'" class="btn-ghost text-xs" :disabled="busy === row.id" @click.stop="resend(row)">
          <UiSpinner v-if="busy === row.id" /> Resend
        </button>
      </template>
    </AdminTable>

    <AdminInviteCustomerModal v-model="inviting" @invited="list.reload()" />
  </div>
</template>
