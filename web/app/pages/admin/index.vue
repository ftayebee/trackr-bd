<script setup lang="ts">
import { Building2, CircleAlert, CreditCard, Wallet } from 'lucide-vue-next'
import type { AdminOverview } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Overview · Admin · Trackr' })

const data = ref<AdminOverview | null>(null)
const error = ref('')
async function load() {
  error.value = ''
  try {
    data.value = await api<AdminOverview>('/api/v1/admin/overview')
  } catch (e) {
    error.value = toApiError(e).message
  }
}
onMounted(load)

const containerTotal = computed(() => Object.values(data.value?.containers_by_status ?? {}).reduce((a, n) => a + n, 0))
const statusOrder = ['running', 'provisioning', 'awaiting_config', 'paused', 'disabled', 'error']
const statuses = computed(() => Object.entries(data.value?.containers_by_status ?? {})
  .sort(([a], [b]) => (statusOrder.indexOf(a) + 99) % 99 - (statusOrder.indexOf(b) + 99) % 99))
</script>

<template>
  <div>
    <AdminPageHeader title="Overview" subtitle="Customers, revenue and platform health." />
    <p v-if="error" class="text-sm text-bad">{{ error }} <button class="underline" @click="load">Retry</button></p>

    <div v-if="!data && !error" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-busy="true">
      <UiStatCard v-for="i in 4" :key="i" label="Loading" loading />
    </div>

    <template v-if="data">
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <UiStatCard label="MRR" :value="fmtMoney(data.mrr_cents)" :icon="Wallet" hint="Annual plans counted at a twelfth, before tax" />
        <UiStatCard label="Paid subscriptions" :value="fmtNumber(data.subscriptions.active)" :icon="CreditCard" tone="sky" to="/admin/subscriptions">
          <span :class="data.subscriptions.past_due ? 'font-semibold text-bad' : ''">{{ data.subscriptions.past_due }} past due</span>
        </UiStatCard>
        <UiStatCard label="Customers" :value="fmtNumber(data.customers.total)" :icon="Building2" tone="violet" to="/admin/customers" :hint="`+${data.customers.new_7d} in 7 days · +${data.customers.new_30d} in 30`" />
        <UiStatCard label="Needs attention" :value="data.failing_domains + data.containers_over_limit" :icon="CircleAlert" :tone="data.failing_domains + data.containers_over_limit ? 'rose' : 'amber'">
          <NuxtLink to="/admin/domains?failing=1" class="hover:text-signal"><span class="font-semibold" :class="data.failing_domains ? 'text-bad' : ''">{{ data.failing_domains }}</span> failing domains</NuxtLink>
          ·
          <NuxtLink to="/admin/containers?limit=over" class="hover:text-signal"><span class="font-semibold" :class="data.containers_over_limit ? 'text-warn' : ''">{{ data.containers_over_limit }}</span> over limit</NuxtLink>
        </UiStatCard>
      </div>

      <div class="mt-6 card p-5">
        <div class="flex items-baseline justify-between">
          <h2 class="font-display text-lg font-semibold">Containers</h2>
          <span class="text-xs text-muted">{{ fmtNumber(containerTotal) }} total</span>
        </div>
        <div v-if="containerTotal" class="mt-3 flex h-2 overflow-hidden rounded-full bg-surface-2" aria-hidden="true">
          <div v-for="[status, n] in statuses" :key="status" :style="{ width: `${(n / containerTotal) * 100}%` }"
               :class="{ 'bg-ok': status === 'running', 'bg-server': status === 'provisioning', 'bg-warn': ['awaiting_config', 'paused'].includes(status), 'bg-bad': ['error', 'disabled'].includes(status) }" />
        </div>
        <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm">
          <li v-for="[status, n] in statuses" :key="status">
            <NuxtLink :to="`/admin/containers?status=${status}`" class="flex items-center gap-2 hover:text-signal"><UiStatusBadge :status="status" /> {{ fmtNumber(n) }}</NuxtLink>
          </li>
          <li v-if="!containerTotal" class="text-muted">No containers yet.</li>
        </ul>
      </div>

      <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="card overflow-hidden">
          <div class="flex items-center justify-between border-b border-line px-5 py-3">
            <h2 class="font-display text-lg font-semibold">Recent transactions</h2>
            <NuxtLink to="/admin/invoices" class="text-xs text-muted hover:text-signal">All invoices</NuxtLink>
          </div>
          <ul class="divide-y divide-line text-sm">
            <li v-for="t in data.recent_transactions" :key="t.id" class="flex items-center justify-between gap-3 px-5 py-2.5">
              <div class="min-w-0">
                <p class="truncate"><NuxtLink v-if="t.customer" :to="`/admin/customers/${t.customer.id}?tab=invoices`" class="hover:text-signal">{{ t.customer.name }}</NuxtLink><span v-else class="text-muted">{{ t.billing_email ?? 'Unlinked' }}</span></p>
                <p class="text-xs text-faint">{{ t.invoice_number ?? t.paddle_id }} · {{ fmtDate(t.billed_at) }}</p>
              </div>
              <div class="flex shrink-0 items-center gap-2">
                <span class="tabular-nums">{{ fmtMoney(t.total_cents, t.currency) }}</span>
                <UiStatusBadge :status="t.status" />
              </div>
            </li>
            <li v-if="!data.recent_transactions.length" class="px-5 py-6 text-center text-muted">No transactions yet.</li>
          </ul>
        </section>
        <section class="card overflow-hidden">
          <div class="flex items-center justify-between border-b border-line px-5 py-3">
            <h2 class="font-display text-lg font-semibold">Recent signups</h2>
            <NuxtLink to="/admin/customers" class="text-xs text-muted hover:text-signal">All customers</NuxtLink>
          </div>
          <ul class="divide-y divide-line text-sm">
            <li v-for="w in data.recent_signups" :key="w.id" class="flex items-center justify-between gap-3 px-5 py-2.5">
              <div class="min-w-0">
                <NuxtLink :to="`/admin/customers/${w.id}`" class="truncate font-medium hover:text-signal">{{ w.name }}</NuxtLink>
                <p class="truncate text-xs text-faint">{{ w.owner?.email }}</p>
              </div>
              <span class="shrink-0 text-xs text-muted">{{ timeAgo(w.created_at) }}</span>
            </li>
            <li v-if="!data.recent_signups.length" class="px-5 py-6 text-center text-muted">No customers yet.</li>
          </ul>
        </section>
      </div>
    </template>
  </div>
</template>
