<script setup lang="ts">
import type { AdminSubscription } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Subscriptions · Admin · Trackr' })

const route = useRoute()
const paddle = computed(() => route.query.source === 'paddle')
const list = useAdminList<AdminSubscription>('/api/v1/admin/subscriptions', ['status', 'plan'], { enabled: () => paddle.value })
const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})
const statuses = ['active', 'trialing', 'past_due', 'paused', 'canceled']
const mrr = computed(() => list.rows.value.reduce((a, s) => a + s.mrr_cents, 0))

const columns = [
  { key: 'customer', label: 'Customer / container' },
  { key: 'plan', label: 'Plan' },
  { key: 'status', label: 'Status' },
  { key: 'next', label: 'Next bill', class: 'hidden md:table-cell' },
  { key: 'mrr', label: 'MRR', class: 'hidden md:table-cell' },
  { key: 'actions', label: '' },
]
function replace(updated: AdminSubscription) {
  const i = list.rows.value.findIndex(r => r.id === updated.id)
  if (i >= 0) list.rows.value[i] = updated
}
</script>

<template>
  <div>
    <AdminPageHeader title="Subscriptions" :subtitle="paddle ? `One Paddle subscription per paid container. MRR on this page: ${fmtMoney(mrr)}.` : 'Containers paid in taka: through EPS, bKash or SSLCommerz, or marked paid by hand.'" />

    <AdminBillingSource />

    <AdminGatewaySubscriptionTable v-if="!paddle" class="mt-6" show-filters />

    <template v-else>
    <div class="mt-6 flex flex-wrap items-center gap-2">
      <input v-model="search" type="search" class="input w-full sm:w-80" placeholder="Customer, container, email or sub_…" aria-label="Search subscriptions">
      <select class="input w-auto" :value="list.query.value.status ?? ''" aria-label="Status" @change="list.setQuery({ status: ($event.target as HTMLSelectElement).value || null })">
        <option value="">Any status</option>
        <option v-for="s in statuses" :key="s" :value="s">{{ s.replace('_', ' ') }}</option>
      </select>
      <select class="input w-auto" :value="list.query.value.plan ?? ''" aria-label="Plan" @change="list.setQuery({ plan: ($event.target as HTMLSelectElement).value || null })">
        <option value="">Any plan</option>
        <option value="pro">Pro</option>
        <option value="business">Business</option>
      </select>
    </div>

    <p v-if="list.error.value" class="mt-6 text-sm text-bad">{{ list.error.value }}</p>
    <AdminTable class="mt-4" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value" empty="No subscriptions match." @page="list.setPage">
      <template #cell-customer="{ row }">
        <NuxtLink v-if="row.customer" :to="`/admin/customers/${row.customer.id}?tab=subscriptions`" class="font-medium hover:text-signal">{{ row.customer.name }}</NuxtLink>
        <p class="text-xs text-muted">
          <NuxtLink v-if="row.container && !row.container.deleted" :to="`/admin/containers/${row.container.id}`" class="hover:text-signal">{{ row.container.name }}</NuxtLink>
          <span v-else>{{ row.container ? `${row.container.name} (deleted)` : 'Unknown container' }}</span>
          · {{ row.billing_email }}
        </p>
      </template>
      <template #cell-plan="{ row }">
        {{ row.plan?.name ?? '—' }} <span v-if="row.interval" class="text-xs text-muted">{{ periodLabel(row.interval).toLowerCase() }}</span>
        <p v-if="row.scheduled" class="text-xs text-faint">→ {{ row.scheduled.plan.name }} {{ fmtDate(row.scheduled.at) }}</p>
      </template>
      <template #cell-status="{ row }">
        <span :class="{ 'text-ok': row.status === 'active', 'text-bad': row.status === 'past_due', 'text-warn': row.status === 'paused', 'text-faint': row.status === 'canceled' }">{{ row.status.replace('_', ' ') }}</span>
        <p v-if="row.ends_at && row.status !== 'canceled'" class="text-xs text-warn">ends {{ fmtDate(row.ends_at) }}</p>
      </template>
      <template #cell-next="{ row }">{{ row.next_billed_at ? `${fmtDate(row.next_billed_at)} · ${fmtMoney(row.amount_cents)}` : '—' }}</template>
      <template #cell-mrr="{ row }">{{ fmtMoney(row.mrr_cents) }}</template>
      <template #cell-actions="{ row }"><AdminSubscriptionActions :sub="row" compact @updated="replace" /></template>
    </AdminTable>
    </template>
  </div>
</template>
