<script setup lang="ts">
import type { AdminGatewayInvoice } from '~/utils/admin-types'

/**
 * Taka invoices (EPS, bKash, SSLCommerz, paid by hand) and Stripe's: the ones not billed through Paddle. Each opens
 * as the PDF the customer gets. Used by Admin → Invoices and Admin → Payment gateways.
 */
const props = withDefaults(defineProps<{ showFilters?: boolean, enabled?: boolean }>(), { enabled: true })

const list = useAdminList<AdminGatewayInvoice>('/api/v1/admin/gateway-invoices', ['gateway', 'status'], { enabled: () => props.enabled !== false })
const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})
defineExpose({ reload: list.reload })

const statuses = ['open', 'paid', 'paid_late', 'void']
const columns = [
  { key: 'number', label: 'Invoice' },
  { key: 'customer', label: 'Customer / container' },
  { key: 'amount', label: 'Amount' },
  { key: 'status', label: 'Status' },
  { key: 'paid', label: 'Paid', class: 'hidden md:table-cell' },
  { key: 'pdf', label: '', class: 'text-right' },
]
const tone: Record<string, string> = { paid: 'text-ok', open: 'text-warn', paid_late: 'text-bad' }
</script>

<template>
  <div>
    <div v-if="showFilters" class="flex flex-wrap items-center gap-2">
      <input v-model="search" type="search" class="input w-full sm:w-80" placeholder="Customer, email, container or TRK-…" aria-label="Search taka invoices">
      <select class="input w-auto min-w-40" :value="list.query.value.gateway ?? ''" aria-label="Gateway" @change="list.setQuery({ gateway: ($event.target as HTMLSelectElement).value || null })">
        <option value="">Any gateway</option>
        <option v-for="g in ['eps', 'bkash', 'sslcommerz', 'stripe']" :key="g" :value="g">{{ g }}</option>
      </select>
      <select class="input w-auto min-w-40" :value="list.query.value.status ?? ''" aria-label="Status" @change="list.setQuery({ status: ($event.target as HTMLSelectElement).value || null })">
        <option value="">Any status</option>
        <option v-for="s in statuses" :key="s" :value="s">{{ s.replace('_', ' ') }}</option>
      </select>
    </div>
    <p v-if="list.error.value" class="mt-4 text-sm text-bad">{{ list.error.value }}</p>

    <AdminTable :class="showFilters ? 'mt-4' : ''" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value"
      empty="No taka invoices yet." @page="list.setPage">
      <template #cell-number="{ row }"><span class="font-mono text-xs">{{ row.number }}</span><p class="text-xs text-muted">{{ row.plan.name }} · {{ periodLabel(row.interval).toLowerCase() }}</p></template>
      <template #cell-customer="{ row }">
        <NuxtLink :to="`/admin/customers/${row.workspace.id}?tab=invoices`" class="font-medium hover:text-signal">{{ row.workspace.name }}</NuxtLink>
        <p class="text-xs text-muted">{{ row.container ? `${row.container.name}${row.container.deleted ? ' (deleted)' : ''}` : '—' }}</p>
      </template>
      <template #cell-amount="{ row }">{{ fmtMinor(row.amount_minor, row.currency) }}</template>
      <template #cell-status="{ row }">
        <span :class="tone[row.status] ?? 'text-faint'">{{ row.status === 'paid_late' ? 'paid late: refund' : row.status }}</span>
        <p v-if="row.status === 'open'" class="text-xs text-muted">due {{ fmtDate(row.due_at) }}</p>
      </template>
      <template #cell-paid="{ row }">
        <template v-if="row.paid_at">
          {{ fmtDate(row.paid_at) }}
          <p class="text-xs text-muted">{{ row.paid_gateway ?? 'manual' }}<template v-if="row.reference"> · <span class="font-mono">{{ row.reference }}</span></template></p>
        </template>
        <span v-else class="text-faint">—</span>
      </template>
      <template #cell-pdf="{ row }">
        <a :href="`/api/v1/admin/gateway-invoices/${row.id}/pdf`" target="_blank" rel="noopener" class="text-xs text-signal hover:underline">PDF</a>
      </template>
    </AdminTable>
  </div>
</template>
