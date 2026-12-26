<script setup lang="ts">
import type { UsageRange } from '~/composables/useWorkspaceUsage'
import { fmtCount, shortDay, sinceDay } from '~/utils/usage-charts'

/** Top events and purchases per day of one container. */
const props = defineProps<{ workspaceId: string, containerId: string }>()

const HEIGHT = 220

const days = ref<UsageRange>(30)
const { usage, error, loading, load } = useWorkspaceUsage(() => props.workspaceId, days, () => props.containerId)

const purchasePoints = computed(() => (usage.value?.purchases ?? []).map(p => ({ label: shortDay(p.date), value: p.count })))
const topEvent = computed(() => Math.max(1, ...(usage.value?.events ?? []).map(e => e.count)))
const since = computed(() => usage.value?.events_since ? sinceDay(usage.value.events_since, new Date()) : null)
</script>

<template>
  <section aria-labelledby="events-h" :aria-busy="loading" data-testid="event-charts">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <h2 id="events-h" class="font-display text-xl font-semibold">Events</h2>
      <AppRangeToggle v-model="days" />
    </div>

    <div v-if="error" class="card p-5">
      <p role="alert" class="text-sm text-bad">Events could not be loaded. {{ error }}</p>
      <button type="button" class="btn-ghost mt-3 px-2.5 py-1 text-xs" data-testid="events-retry" @click="load">Try again</button>
    </div>

    <!-- Nothing counted for this container yet: one line, not two empty charts. -->
    <p v-else-if="usage && !since" class="card p-5 text-sm text-muted" data-testid="events-none">
      No events counted for this container yet. Counting starts with its next event: a GA4-format hit, or an order the WordPress plugin sends on confirmation.
    </p>

    <!-- While a new range loads, the last charts stay in place, dimmed. -->
    <div v-else class="grid grid-cols-1 gap-4 lg:grid-cols-2">
      <div class="card min-w-0 p-5" data-testid="chart-events">
        <div class="flex items-start justify-between gap-3">
          <div>
            <h3 class="text-sm font-semibold">Top events</h3>
            <p class="mt-0.5 text-xs text-muted">From GA4-format hits and the plugin's confirmed orders</p>
          </div>
          <p v-if="usage" class="font-display text-xl font-bold">{{ fmtCount(usage.events_total) }}</p>
          <div v-else class="skeleton h-7 w-16" />
        </div>
        <div v-if="!usage" class="skeleton mt-4" :style="{ height: `${HEIGHT}px` }" />
        <div v-else class="mt-4 transition-opacity" :class="{ 'opacity-50': loading }" :style="{ minHeight: `${HEIGHT}px` }">
          <p v-if="!usage.events.length" class="text-sm text-muted">No events in the last {{ usage.days }} days.</p>
          <ol v-else>
            <li v-for="e in usage.events" :key="e.name" class="grid h-6 grid-cols-[minmax(0,6.5rem)_minmax(0,1fr)_4rem] items-center gap-3 text-xs sm:grid-cols-[minmax(0,10rem)_minmax(0,1fr)_4rem]">
              <span class="mono truncate" :class="{ 'text-muted': e.name === '(other)' }" :title="e.name">{{ e.name }}</span>
              <span class="h-2.5" aria-hidden="true"><span class="block h-full min-w-px rounded-r bg-server" :style="{ width: `${e.count / topEvent * 100}%` }" /></span>
              <span class="text-right font-medium tabular-nums">{{ fmtCount(e.count) }}</span>
            </li>
          </ol>
        </div>
        <p class="mt-3 min-h-4 text-xs text-muted"><template v-if="since">Counted since {{ since }}</template></p>
      </div>

      <div class="card min-w-0 p-5" data-testid="chart-purchases">
        <div class="flex items-start justify-between gap-3">
          <div>
            <h3 class="text-sm font-semibold">Purchases</h3>
            <p class="mt-0.5 text-xs text-muted">Number of <span class="mono">purchase</span> events per day, not revenue. From GA4-format hits and orders the WordPress plugin sends on confirmation</p>
          </div>
          <p v-if="usage" class="font-display text-xl font-bold">{{ fmtCount(usage.purchases_total) }}</p>
          <div v-else class="skeleton h-7 w-16" />
        </div>
        <div v-if="!usage" class="skeleton mt-4" :style="{ height: `${HEIGHT}px` }" />
        <p v-else-if="!usage.purchases_total" class="mt-4 text-sm text-muted transition-opacity" :class="{ 'opacity-50': loading }" :style="{ minHeight: `${HEIGHT}px` }">No purchases in the last {{ usage.days }} days. A shop whose plugin sends Purchase "When the order is confirmed" needs plugin 1.1.1 or newer for those orders to be counted.</p>
        <UiBarChart v-else class="mt-4 transition-opacity" :class="{ 'opacity-50': loading }" tone="server" :points="purchasePoints" :height="HEIGHT" :aria-label="`Purchase events per day, last ${usage.days} days`" />
        <p class="mt-3 min-h-4 text-xs text-muted"><template v-if="since">Counted since {{ since }}</template></p>
      </div>
    </div>
  </section>
</template>
