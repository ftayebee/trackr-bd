<script setup lang="ts">
/** The container's recent requests from the gateway's log: the newest 1,000, kept for the plan's retention days. */
interface LogEntry { at: string, method: string, path: string, host: string, status: number, duration_ms: number, bytes: number, event: string | null }

const props = defineProps<{ containerId: string }>()
const entries = ref<LogEntry[]>([])
const retention = ref<number | null>(null)
const error = ref('')
const loading = ref(true)
const refreshing = ref(false)

async function load() {
  refreshing.value = true
  try {
    const res = await api<{ retention_days: number, entries: LogEntry[] }>(`/api/v1/containers/${props.containerId}/requests`)
    retention.value = res.retention_days
    entries.value = res.entries
    error.value = ''
  } catch (e) {
    error.value = toApiError(e).message
  } finally {
    loading.value = false
    refreshing.value = false
  }
}

// Refresh every 10 s, only while the tab is visible and the plan keeps a log.
let timer: ReturnType<typeof setInterval> | undefined
function tick() { if (document.visibilityState === 'visible' && retention.value !== 0) load() }
onMounted(() => { load(); timer = setInterval(tick, 10000) })
onBeforeUnmount(() => clearInterval(timer))

const shown = computed(() => entries.value.slice(0, 200))
function time(iso: string) { return new Date(iso).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' }) }
function tone(s: number) { return s >= 500 ? 'text-bad' : s >= 400 ? 'text-warn' : 'text-ok' }
</script>

<template>
  <section aria-labelledby="requests-h" class="min-w-0">
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
      <h2 id="requests-h" class="font-display text-xl font-semibold">Requests</h2>
      <div v-if="retention" class="flex items-center gap-3">
        <span class="text-xs text-faint" data-testid="requests-scope">{{ requestLogScope(retention) }} · newest first · refreshes every 10 s</span>
        <button type="button" class="btn-ghost px-2.5 py-1 text-xs" :disabled="refreshing" data-testid="requests-refresh" @click="load">
          {{ refreshing ? 'Refreshing…' : 'Refresh' }}
        </button>
      </div>
    </div>

    <div v-if="loading" class="card mt-4 h-32 animate-pulse" />
    <p v-else-if="error" class="mt-4 text-sm text-bad">{{ error }}</p>
    <div v-else-if="retention === 0" class="card mt-4 p-5 text-sm text-muted">
      The request log is part of Pro (3 days) and Business (10 days). Upgrade this container to see each request your server receives: path, status and GA4 event.
    </div>
    <div v-else-if="!entries.length" class="card mt-4 p-5 text-sm text-muted">
      No requests yet. Once your site sends tracking through this container, each request shows here within a few seconds.
    </div>
    <div v-else class="card mt-4 overflow-x-auto">
      <table class="w-full text-left text-xs">
        <thead class="text-faint">
          <tr class="border-b border-line">
            <th class="th-label px-4 py-2.5">Time</th><th class="th-label px-2 py-2.5">Request</th><th class="th-label px-2 py-2.5">Event</th>
            <th class="th-label px-2 py-2.5 text-right">Status</th><th class="th-label px-4 py-2.5 text-right">Time taken</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(e, i) in shown" :key="`${e.at}-${i}`" class="border-b border-line/60 last:border-0">
            <td class="whitespace-nowrap px-4 py-2 text-muted">{{ time(e.at) }}</td>
            <td class="mono max-w-[22rem] truncate px-2 py-2" :title="`${e.host}${e.path}`"><span class="text-faint">{{ e.method }}</span> {{ e.path }}</td>
            <td class="mono px-2 py-2 text-server">{{ e.event ?? '' }}</td>
            <td class="mono px-2 py-2 text-right" :class="tone(e.status)">{{ e.status }}</td>
            <td class="mono whitespace-nowrap px-4 py-2 text-right text-muted">{{ e.duration_ms.toFixed(0) }} ms</td>
          </tr>
        </tbody>
      </table>
      <p v-if="entries.length > shown.length" class="px-4 py-2 text-xs text-faint">Showing the newest {{ shown.length }} of {{ entries.length }}.</p>
    </div>
  </section>
</template>
