<script setup lang="ts">
import type { AdminGatewaySubscription } from '~/utils/admin-types'

/**
 * Taka subscriptions (EPS, bKash, SSLCommerz) and Stripe's: the ones not billed through Paddle. Used by
 * Admin → Subscriptions, Admin → Payment gateways and the customer's Subscriptions tab.
 */
const props = withDefaults(defineProps<{ workspace?: string, showFilters?: boolean, enabled?: boolean }>(), { enabled: true })

const list = useAdminList<AdminGatewaySubscription>(
  () => props.workspace ? `/api/v1/admin/gateway-subscriptions?workspace=${props.workspace}` : '/api/v1/admin/gateway-subscriptions',
  props.workspace ? [] : ['gateway', 'status'],
  { enabled: () => props.enabled !== false },
)
const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})
defineExpose({ reload: list.reload })

const statuses = ['pending', 'active', 'past_due', 'canceled', 'ended']
const columns = [
  { key: 'customer', label: 'Customer / container' },
  { key: 'plan', label: 'Plan' },
  { key: 'gateway', label: 'Gateway' },
  { key: 'status', label: 'Status' },
  { key: 'period', label: 'Paid until', class: 'hidden md:table-cell' },
]
const tone: Record<string, string> = { active: 'text-ok', past_due: 'text-bad', pending: 'text-muted' }
</script>

<template>
  <div>
    <div v-if="showFilters" class="flex flex-wrap items-center gap-2">
      <input v-model="search" type="search" class="input w-full sm:w-80" placeholder="Customer, email or container" aria-label="Search taka subscriptions">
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
      empty="No taka subscriptions yet." @page="list.setPage">
      <template #cell-customer="{ row }">
        <NuxtLink :to="`/admin/customers/${row.workspace.id}?tab=subscriptions`" class="font-medium hover:text-signal">{{ row.workspace.name }}</NuxtLink>
        <p class="text-xs text-muted">
          <NuxtLink v-if="row.container && !row.container.deleted" :to="`/admin/containers/${row.container.id}`" class="hover:text-signal">{{ row.container.name }}</NuxtLink>
          <template v-else>{{ row.container ? `${row.container.name} (deleted)` : '—' }}</template>
        </p>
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
  </div>
</template>
