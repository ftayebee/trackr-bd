<script setup lang="ts">
import type { AdminGatewayInvoice } from '~/utils/admin-types'

/** One customer's invoices from the taka gateways and Stripe, each openable as the PDF the customer gets. */
const props = defineProps<{ workspace: string }>()
const rows = ref<AdminGatewayInvoice[] | null>(null)
onMounted(async () => {
  try {
    rows.value = (await api<{ data: AdminGatewayInvoice[] }>('/api/v1/admin/gateway-invoices', { query: { workspace: props.workspace } })).data
  } catch { rows.value = [] }
})
const tone: Record<string, string> = { paid: 'text-ok', open: 'text-warn', paid_late: 'text-bad', void: 'text-faint' }
</script>

<template>
  <section class="card overflow-hidden">
    <h2 class="border-b border-line px-6 py-4 font-display text-lg font-semibold">Invoices</h2>
    <div v-if="!rows" class="h-20 animate-pulse" />
    <p v-else-if="!rows.length" class="p-6 text-sm text-muted">No invoices from EPS, bKash, SSLCommerz or Stripe.</p>
    <table v-else class="w-full text-left text-sm">
      <thead class="th-label border-b border-line bg-surface-2/70 text-left">
        <tr><th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Status</th><th class="hidden px-4 py-3 md:table-cell">Paid</th><th class="px-4 py-3" /></tr>
      </thead>
      <tbody>
        <tr v-for="r in rows" :key="r.id" class="border-b border-line/60 last:border-0">
          <td class="px-4 py-3"><span class="mono text-xs">{{ r.number }}</span><p class="text-xs text-muted">{{ r.plan.name }} · {{ r.container?.name ?? '—' }}</p></td>
          <td class="px-4 py-3">{{ fmtMinor(r.amount_minor, r.currency) }}</td>
          <td class="px-4 py-3"><span :class="tone[r.status] ?? 'text-faint'">{{ r.status.replace('_', ' ') }}</span><p v-if="r.status === 'open'" class="text-xs text-muted">due {{ fmtDate(r.due_at) }}</p></td>
          <td class="hidden px-4 py-3 md:table-cell"><template v-if="r.paid_at">{{ fmtDate(r.paid_at) }}<p class="text-xs text-muted">{{ r.paid_gateway ?? 'manual' }}</p></template><span v-else class="text-faint">—</span></td>
          <td class="px-4 py-3 text-right"><a :href="`/api/v1/admin/gateway-invoices/${r.id}/pdf`" target="_blank" rel="noopener" class="text-xs text-signal hover:underline">PDF</a></td>
        </tr>
      </tbody>
    </table>
  </section>
</template>
