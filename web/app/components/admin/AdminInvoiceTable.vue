<script setup lang="ts">
import type { AdminInvoice } from '~/utils/admin-types'

/** Invoices list with refund, used by Admin → Invoices and the customer's Invoices tab. */
const props = defineProps<{ workspace?: string, showFilters?: boolean }>()

const toast = useToast()
const list = useAdminList<AdminInvoice>(
  () => props.workspace ? `/api/v1/admin/invoices?workspace=${props.workspace}` : '/api/v1/admin/invoices',
  props.workspace ? [] : ['status', 'from', 'to'],
)
const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})

// Refund
const refundFor = ref<AdminInvoice | null>(null)
const refund = reactive({ type: 'full' as 'full' | 'partial', reason: '', amounts: {} as Record<string, string> })
const refundErrors = ref<Record<string, string[]>>({})
const busy = ref(false)
async function openRefund(i: AdminInvoice) {
  refundErrors.value = {}
  Object.assign(refund, { type: 'full', reason: '', amounts: {} })
  refundFor.value = (await api<{ data: AdminInvoice }>(`/api/v1/admin/invoices/${i.id}`)).data
}
async function submitRefund() {
  if (!refundFor.value) return
  busy.value = true
  refundErrors.value = {}
  const items = Object.entries(refund.amounts).filter(([, v]) => Number(v) > 0).map(([item_id, v]) => ({ item_id, amount_cents: Math.round(Number(v) * 100) }))
  try {
    const res = await api<{ data: AdminInvoice }>(`/api/v1/admin/invoices/${refundFor.value.id}/refund`, { method: 'POST', body: { type: refund.type, reason: refund.reason, items: refund.type === 'partial' ? items : undefined } })
    const idx = list.rows.value.findIndex(r => r.id === res.data.id)
    if (idx >= 0) list.rows.value[idx] = res.data
    toast.ok('Refund sent to Paddle for review')
    refundFor.value = null
  } catch (e) {
    const err = toApiError(e)
    refundErrors.value = err.errors
    if (!Object.keys(err.errors).length) toast.bad(err.message)
  } finally { busy.value = false }
}

const columns = computed(() => [
  { key: 'billed_at', label: 'Date' },
  { key: 'number', label: 'Invoice' },
  ...(props.workspace ? [] : [{ key: 'customer', label: 'Customer' }]),
  { key: 'total', label: 'Amount' },
  { key: 'status', label: 'Status' },
  { key: 'actions', label: '' },
])
const refundModel = computed({ get: () => !!refundFor.value, set: (v: boolean) => { if (!v) refundFor.value = null } })
defineExpose({ reload: list.reload })
</script>

<template>
  <div>
    <div v-if="showFilters" class="flex flex-wrap items-center gap-2">
      <input v-model="search" type="search" class="input w-full sm:w-72" placeholder="Invoice number, txn_…, customer or email" aria-label="Search invoices">
      <select class="input w-auto" :value="list.query.value.status ?? ''" aria-label="Status" @change="list.setQuery({ status: ($event.target as HTMLSelectElement).value || null })">
        <option value="">Any status</option>
        <option value="completed">Paid</option>
        <option value="billed">Due</option>
        <option value="past_due">Overdue</option>
        <option value="canceled">Void</option>
      </select>
      <label class="text-xs text-muted">From <input type="date" class="input ml-1 w-auto" :value="list.query.value.from ?? ''" @change="list.setQuery({ from: ($event.target as HTMLInputElement).value || null })"></label>
      <label class="text-xs text-muted">To <input type="date" class="input ml-1 w-auto" :value="list.query.value.to ?? ''" @change="list.setQuery({ to: ($event.target as HTMLInputElement).value || null })"></label>
    </div>

    <p v-if="list.error.value" class="mt-4 text-sm text-bad">{{ list.error.value }}</p>
    <AdminTable class="mt-4" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value" empty="No invoices." @page="list.setPage">
      <template #cell-billed_at="{ row }">{{ fmtDate(row.billed_at) }}</template>
      <template #cell-number="{ row }">
        <span class="mono text-xs">{{ row.invoice_number ?? row.paddle_id }}</span>
        <p class="text-xs text-faint">{{ row.kind === 'one_off' ? 'Manual invoice' : row.kind === 'container_plan' ? 'Invoiced plan' : row.container?.name ?? '' }}</p>
      </template>
      <template #cell-customer="{ row }">
        <NuxtLink v-if="row.customer" :to="`/admin/customers/${row.customer.id}?tab=invoices`" class="hover:text-signal">{{ row.customer.name }}</NuxtLink>
        <span v-else class="text-faint">Unlinked</span>
        <p class="text-xs text-muted">{{ row.billing_email }}</p>
      </template>
      <template #cell-total="{ row }">{{ fmtMoney(row.total_cents, row.currency) }}</template>
      <template #cell-status="{ row }">
        {{ row.status.replace('_', ' ') }}
        <p v-if="row.refund_status" class="text-xs text-warn">refund {{ row.refund_status.replace('_', ' ') }}</p>
      </template>
      <template #cell-actions="{ row }">
        <div class="flex flex-wrap justify-end gap-1.5" @click.stop>
          <a :href="`/api/v1/admin/invoices/${row.id}/pdf`" target="_blank" rel="noopener" class="btn-ghost px-2 py-1 text-xs">PDF</a>
          <UiCopy v-if="row.checkout_url && row.status !== 'completed'" :value="row.checkout_url" />
          <button v-if="row.status === 'completed' && !['pending_approval', 'approved'].includes(row.refund_status ?? '')" class="btn-ghost px-2 py-1 text-xs" @click="openRefund(row)">Refund</button>
          <a :href="row.paddle_url" target="_blank" rel="noopener" class="btn-ghost px-2 py-1 text-xs">Paddle ↗</a>
        </div>
      </template>
    </AdminTable>

    <UiModal v-model="refundModel" title="Refund">
      <form v-if="refundFor" class="space-y-4" @submit.prevent="submitRefund">
        <p class="text-sm text-muted">{{ refundFor.invoice_number ?? refundFor.paddle_id }} · {{ fmtMoney(refundFor.total_cents, refundFor.currency) }}. Paddle reviews refunds before money moves; the status updates here.</p>
        <label class="flex items-center gap-2 text-sm"><input v-model="refund.type" type="radio" value="full"> Full refund</label>
        <label class="flex items-center gap-2 text-sm"><input v-model="refund.type" type="radio" value="partial" :disabled="!refundFor.items?.length"> Part of it, by line</label>
        <div v-if="refund.type === 'partial'" class="space-y-2">
          <div v-for="item in refundFor.items" :key="item.id" class="flex items-center justify-between gap-3 text-sm">
            <span>{{ item.description }} <span class="text-xs text-muted">({{ fmtMoney(item.total_cents) }})</span></span>
            <input v-model="refund.amounts[item.id]" inputmode="decimal" class="input w-28" placeholder="0.00" :aria-label="`Refund for ${item.description}`">
          </div>
          <p v-if="refundErrors.items" class="text-xs text-bad">{{ refundErrors.items[0] }}</p>
        </div>
        <UiField id="refund-reason" label="Reason (shown to the customer)" :error="refundErrors.reason">
          <textarea id="refund-reason" v-model="refund.reason" rows="2" class="input mt-1.5 w-full" required />
        </UiField>
        <div class="flex justify-end gap-2">
          <button type="button" class="btn-ghost" @click="refundFor = null">Cancel</button>
          <button class="btn-danger" :disabled="busy">Request refund</button>
        </div>
      </form>
    </UiModal>
  </div>
</template>
