<script setup lang="ts">
import type { UsageRange } from '~/composables/useWorkspaceUsage'
import type { Container } from '~/utils/types'
import { fmtCount, shortDay } from '~/utils/usage-charts'

/** Requests per day for the workspace or one of its containers. The quota slot sits beside the chart. */
const props = defineProps<{ workspaceId: string, containers: Pick<Container, 'id' | 'name'>[] }>()
/** The chosen container is unknown to the API: the containers list is out of date and needs loading again. */
const emit = defineEmits<{ stale: [] }>()

const HEIGHT = 220

const days = ref<UsageRange>(30)
const container = ref('')
// Another workspace: drop the filter first, so the new workspace's numbers are fetched once.
watch(() => props.workspaceId, () => { container.value = '' }, { flush: 'sync' })
const { usage, error, loading, load } = useWorkspaceUsage(() => props.workspaceId, days, () => container.value, () => emit('stale'))
// The chosen container was deleted meanwhile: go back to all of them, which loads again.
watch(() => props.containers, (list) => { if (!list.some(c => c.id === container.value)) container.value = '' })

const requestPoints = computed(() => (usage.value?.requests ?? []).map(p => ({ label: shortDay(p.date), value: p.count })))
</script>

<template>
  <section aria-labelledby="usage-h" :aria-busy="loading" data-testid="usage-charts">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <h2 id="usage-h" class="font-display text-lg font-semibold">Usage</h2>
      <div class="flex w-full flex-wrap items-center gap-3 sm:w-auto">
        <AppRangeToggle v-model="days" />
        <select v-model="container" class="input w-full sm:w-52" aria-label="Container">
          <option value="">All containers</option>
          <option v-for="c in containers" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
      </div>
    </div>

    <!-- While a new range or filter loads, the last chart stays in place, dimmed. -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
      <slot name="quota" />

      <div v-if="error" class="card min-w-0 self-start p-5" :class="$slots.quota ? 'lg:col-span-2' : 'lg:col-span-3'">
        <p role="alert" class="text-sm text-bad">Usage could not be loaded. {{ error }}</p>
        <button type="button" class="btn-ghost mt-3 px-2.5 py-1 text-xs" data-testid="usage-retry" @click="load">Try again</button>
      </div>

      <div v-else class="card min-w-0 p-5" :class="$slots.quota ? 'lg:col-span-2' : 'lg:col-span-3'" data-testid="chart-requests">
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
        <p class="mt-3 text-xs text-muted">Top events and purchases are on each container's page.</p>
      </div>
    </div>
  </section>
</template>
