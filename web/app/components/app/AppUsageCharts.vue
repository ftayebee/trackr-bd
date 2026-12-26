<script setup lang="ts">
import type { Container, WorkspaceUsage } from '~/utils/types'
import { fmtCount, shortDay, sinceDay } from '~/utils/usage-charts'

/** Requests, top events and purchases for the workspace or one of its containers. The quota slot sits beside Requests. */
const props = defineProps<{ workspaceId: string, containers: Pick<Container, 'id' | 'name'>[] }>()
/** The chosen container is unknown to the API: the containers list is out of date and needs loading again. */
const emit = defineEmits<{ stale: [] }>()

const RANGES = [7, 30, 90] as const
const HEIGHT = 220

const days = ref<typeof RANGES[number]>(30)
const container = ref('')
const usage = ref<WorkspaceUsage | null>(null)
const error = ref('')
const loading = ref(false)

// Only the newest request may write: a slow answer to an earlier choice is dropped.
let latest = 0
async function load() {
  const request = ++latest
  loading.value = true
  error.value = ''
  try {
    const res = await api<{ data: WorkspaceUsage }>(`/api/v1/workspaces/${props.workspaceId}/usage`, {
      query: { days: days.value, ...(container.value ? { container: container.value } : {}) },
    })
    if (request === latest) usage.value = res.data
  } catch (e) {
    if (request !== latest) return
    usage.value = null
    const { status, message } = toApiError(e)
    error.value = message
    if (status === 404 && container.value) emit('stale')
  } finally {
    if (request === latest) loading.value = false
  }
}
// Another workspace: drop the old one's numbers and filter first, so the watcher below fetches once.
watch(() => props.workspaceId, () => { usage.value = null; container.value = '' }, { flush: 'sync' })
watch([() => props.workspaceId, days, container], load, { immediate: true })
// The chosen container was deleted meanwhile: go back to all of them, which loads again.
watch(() => props.containers, (list) => { if (!list.some(c => c.id === container.value)) container.value = '' })

const requestPoints = computed(() => (usage.value?.requests ?? []).map(p => ({ label: shortDay(p.date), value: p.count })))
const purchasePoints = computed(() => (usage.value?.purchases ?? []).map(p => ({ label: shortDay(p.date), value: p.count })))
const topEvent = computed(() => Math.max(1, ...(usage.value?.events ?? []).map(e => e.count)))
const since = computed(() => usage.value?.events_since ? sinceDay(usage.value.events_since, new Date()) : null)
const NO_EVENTS = 'Events are counted from GA4-format hits. Counting starts with your next event.'
</script>

<template>
  <section aria-labelledby="usage-h" :aria-busy="loading" data-testid="usage-charts">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <h2 id="usage-h" class="font-display text-lg font-semibold">Usage</h2>
      <div class="flex w-full flex-wrap items-center gap-3 sm:w-auto">
        <div class="inline-flex rounded-full bg-surface-2 p-1 text-sm ring-1 ring-line" role="group" aria-label="Range">
          <button
            v-for="r in RANGES" :key="r" type="button" class="rounded-full px-3.5 py-1 transition-colors"
            :class="days === r ? 'bg-signal text-ink' : 'text-muted hover:text-fg'" :aria-pressed="days === r" @click="days = r"
          >{{ r }} days</button>
        </div>
        <select v-model="container" class="input w-full sm:w-52" aria-label="Container">
          <option value="">All containers</option>
          <option v-for="c in containers" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
      </div>
    </div>

    <!-- While a new range or filter loads, the last charts stay in place, dimmed. -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
      <slot name="quota" />

      <div v-if="error" class="card min-w-0 self-start p-5" :class="$slots.quota ? 'lg:col-span-2' : 'lg:col-span-3'">
        <p role="alert" class="text-sm text-bad">Usage could not be loaded. {{ error }}</p>
        <button type="button" class="btn-ghost mt-3 px-2.5 py-1 text-xs" data-testid="usage-retry" @click="load">Try again</button>
      </div>

      <template v-else>
        <div class="card min-w-0 p-5" :class="$slots.quota ? 'lg:col-span-2' : 'lg:col-span-3'" data-testid="chart-requests">
          <div class="flex items-start justify-between gap-3">
            <div>
              <h3 class="text-sm font-semibold">Requests</h3>
              <p class="mt-0.5 text-xs text-muted">Per day, UTC</p>
            </div>
            <p v-if="usage" class="font-display text-xl font-bold">{{ fmtCount(usage.requests_total) }}</p>
            <div v-else class="skeleton h-7 w-16" />
          </div>
          <UiBarChart v-if="usage" class="mt-4 transition-opacity" :class="{ 'opacity-50': loading }" :points="requestPoints" :height="HEIGHT" :aria-label="`Requests per day, last ${usage.days} days`" />
          <div v-else class="skeleton mt-4" :style="{ height: `${HEIGHT}px` }" />
        </div>

        <div class="grid min-w-0 grid-cols-1 gap-4 lg:col-span-3 lg:grid-cols-2">
          <div class="card min-w-0 p-5" data-testid="chart-events">
            <div class="flex items-start justify-between gap-3">
              <div>
                <h3 class="text-sm font-semibold">Top events</h3>
                <p class="mt-0.5 text-xs text-muted">From GA4-format hits</p>
              </div>
              <p v-if="usage" class="font-display text-xl font-bold">{{ fmtCount(usage.events_total) }}</p>
              <div v-else class="skeleton h-7 w-16" />
            </div>
            <div v-if="!usage" class="skeleton mt-4" :style="{ height: `${HEIGHT}px` }" />
            <div v-else class="mt-4 transition-opacity" :class="{ 'opacity-50': loading }" :style="{ minHeight: `${HEIGHT}px` }">
              <p v-if="!since" class="text-sm text-muted">{{ NO_EVENTS }}</p>
              <p v-else-if="!usage.events.length" class="text-sm text-muted">No events in the last {{ usage.days }} days.</p>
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
                <p class="mt-0.5 text-xs text-muted">Number of <span class="mono">purchase</span> events per day from GA4-format hits, not revenue</p>
              </div>
              <p v-if="usage" class="font-display text-xl font-bold">{{ fmtCount(usage.purchases_total) }}</p>
              <div v-else class="skeleton h-7 w-16" />
            </div>
            <div v-if="!usage" class="skeleton mt-4" :style="{ height: `${HEIGHT}px` }" />
            <p v-else-if="!since" class="mt-4 text-sm text-muted" :style="{ minHeight: `${HEIGHT}px` }">{{ NO_EVENTS }}</p>
            <p v-else-if="!usage.purchases_total" class="mt-4 text-sm text-muted transition-opacity" :class="{ 'opacity-50': loading }" :style="{ minHeight: `${HEIGHT}px` }">No purchases in the last {{ usage.days }} days. Purchases the WordPress plugin sends from your server (its "When the order is confirmed" setting) are not counted here yet.</p>
            <UiBarChart v-else class="mt-4 transition-opacity" :class="{ 'opacity-50': loading }" tone="server" :points="purchasePoints" :height="HEIGHT" :aria-label="`Purchase events per day, last ${usage.days} days`" />
            <p class="mt-3 min-h-4 text-xs text-muted"><template v-if="since">Counted since {{ since }}</template></p>
          </div>
        </div>
      </template>
    </div>
  </section>
</template>
