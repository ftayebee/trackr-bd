<script setup lang="ts">
import type { GatewayInvoiceRow, GatewayOption, OpenInvoice } from '~/utils/types'

/** Invoices paid through bKash, SSLCommerz, EPS or Stripe; open ones can be paid here. ?invoice=<id> opens one. */
const props = defineProps<{ workspaceId: string }>()
const route = useRoute()
const router = useRouter()
const rows = ref<GatewayInvoiceRow[]>([])
const gateways = ref<GatewayOption[]>([])
const phone = ref<string | null>(null)
const loaded = ref(false)
const paying = ref<OpenInvoice | null>(null)
const payOpen = ref(false)

onMounted(async () => {
  try {
    const res = await api<{ data: GatewayInvoiceRow[], gateways: GatewayOption[], billing_phone: string | null }>(`/api/v1/workspaces/${props.workspaceId}/gateway-invoices`)
    rows.value = res.data
    gateways.value = res.gateways
    phone.value = res.billing_phone
  } catch { rows.value = [] }
  loaded.value = true
  const wanted = Number(route.query.invoice)
  const row = wanted ? rows.value.find(r => r.id === wanted && r.status === 'open') : undefined
  if (row) pay(row)
  if (route.query.invoice) router.replace({ query: { ...route.query, invoice: undefined } })
})

function pay(row: GatewayInvoiceRow) {
  paying.value = { id: row.id, number: row.number, amount_minor: row.amount_minor, currency: row.currency, due_at: row.due_at }
  payOpen.value = true
}
const label: Record<string, string> = { open: 'Due', paid: 'Paid', paid_late: 'Paid late', void: 'Void' }
</script>

<template>
  <section v-if="loaded" class="card mt-6 overflow-hidden">
    <div class="p-6 pb-3">
      <h2 class="font-display text-lg font-semibold">Invoices</h2>
      <p class="mt-1 text-sm text-muted">Open an invoice to view or download it as a PDF. Each one is also emailed to your billing email.</p>
    </div>
    <p v-if="!rows.length" class="px-6 pb-6 text-sm text-muted">No invoices yet. They appear here after your first payment.</p>
    <div v-else class="relative overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-line text-left">
            <th class="text-[11px] font-semibold uppercase tracking-wide text-muted px-6 py-2">Invoice</th>
            <th class="text-[11px] font-semibold uppercase tracking-wide text-muted px-3 py-2">Container</th>
            <th class="text-[11px] font-semibold uppercase tracking-wide text-muted px-3 py-2">Amount</th>
            <th class="text-[11px] font-semibold uppercase tracking-wide text-muted px-3 py-2">Status</th>
            <th class="px-6 py-2" />
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in rows" :key="r.id" class="border-b border-line last:border-0">
            <td class="px-6 py-3"><span class="font-mono text-xs">{{ r.number }}</span><p class="text-xs text-muted">{{ r.plan.name }} · {{ fmtDate(r.period_start) }}</p></td>
            <td class="px-3 py-3">{{ r.container ? r.container.name : '—' }}</td>
            <td class="px-3 py-3">{{ fmtMinor(r.amount_minor, r.currency) }}</td>
            <td class="px-3 py-3">
              <span :class="{ 'text-warn': r.status === 'open', 'text-ok': r.status === 'paid', 'text-faint': r.status === 'void' }">{{ label[r.status] ?? r.status }}</span>
              <p v-if="r.paid_at" class="text-xs text-muted">{{ fmtDate(r.paid_at) }} · {{ r.paid_gateway }}</p>
              <p v-else-if="r.due_at" class="text-xs text-muted">by {{ fmtDate(r.due_at) }}</p>
            </td>
            <td class="px-6 py-3 text-right">
              <div class="flex items-center justify-end gap-2">
                <NuxtLink :to="`/app/invoices/${r.id}`" class="btn-ghost h-8 px-3 text-[13px]">View</NuxtLink>
                <button v-if="r.status === 'open'" class="btn-primary h-8 px-3 text-[13px]" @click="pay(r)">Pay now</button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <AppPayInvoice v-model="payOpen" :invoice="paying" :gateways="gateways" :phone="phone" />
  </section>
</template>
