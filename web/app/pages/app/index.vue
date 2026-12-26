<script setup lang="ts">
import { Activity, Boxes, Globe, Plus } from 'lucide-vue-next'
import type { Container } from '~/utils/types'
import { accountUsage } from '~/utils/usage'
import { fmtCount, shortDay } from '~/utils/usage-charts'

definePageMeta({ layout: 'dashboard', middleware: 'auth' })
useSeoMeta({ title: 'Containers · Trackr' })

const auth = useAuth()
const containers = ref<Container[] | null>(null)
const error = ref('')

async function load() {
  if (!auth.workspace) return
  error.value = ''
  try {
    containers.value = (await api<{ data: Container[] }>(`/api/v1/workspaces/${auth.workspace.id}/containers`)).data
  } catch (e) {
    error.value = toApiError(e).message
  }
}
const stats = computed(() => {
  const list = containers.value ?? []
  return {
    total: list.length,
    running: list.filter(c => c.status === 'running').length,
    domains: list.reduce((n, c) => n + (c.domains_count ?? 0), 0),
  }
})
// The plan's requests are one pool for the account; each row shows only its container's part.
const pool = computed(() => accountUsage(containers.value ?? []))
const overLimit = computed(() => ['grace', 'blocked'].includes(pool.value?.state ?? ''))
const resets = computed(() => pool.value?.window_ends_at ? shortDay(pool.value.window_ends_at) : null)
watch(() => auth.workspace?.id, () => { containers.value = null; load() }, { immediate: true })
// The account loads once per visit; while a "finish paying" reminder shows, re-check it, as a payment may have landed since.
onMounted(() => { if (auth.user?.intended_plan) auth.fetchMe() })
</script>

<template>
  <div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="page-title">Containers</h1>
        <p class="mt-1 text-sm text-muted">Each container runs one server-side GTM setup on its own first-party domain.</p>
      </div>
      <NuxtLink v-if="auth.canManageInfra" to="/app/containers/new" class="btn-primary md:hidden">
        <Plus class="size-4" /> New container
      </NuxtLink>
    </div>

    <div v-if="containers?.length" class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <UiStatCard label="Containers" :value="stats.total" :icon="Boxes" :hint="`${stats.running} running`" />
      <UiStatCard label="Running" :value="stats.running" :icon="Activity" tone="sky" :hint="stats.running === stats.total ? 'All healthy' : `${stats.total - stats.running} need attention`" />
      <UiStatCard label="Custom domains" :value="stats.domains" :icon="Globe" tone="violet" hint="Custom first-party domains" />
      <UiStatCard label="Requests this month" :value="fmtCount(pool?.requests ?? 0)" :icon="Activity" :tone="overLimit ? 'rose' : 'amber'" data-testid="account-requests">
        <span v-if="pool" :class="{ 'text-bad': overLimit, 'text-warn': pool.state.startsWith('warn') }">of {{ fmtNumber(pool.limit) }}, shared by all containers{{ resets ? ` · resets ${resets}` : '' }}</span>
        <template v-else>Across all containers</template>
      </UiStatCard>
    </div>

    <AppPlanReminder v-if="auth.user?.intended_plan && auth.canManageBilling" :intent="auth.user.intended_plan" :first-container-id="containers?.[0]?.id ?? null" class="mb-6" />

    <p v-if="error" class="text-sm text-bad">{{ error }}</p>

    <div v-else-if="!containers" class="card divide-y divide-line">
      <div v-for="i in 3" :key="i" class="flex items-center gap-3 px-5 py-4">
        <div class="skeleton size-9 rounded-xl" />
        <div class="skeleton h-4 w-48" />
      </div>
    </div>

    <div v-else-if="!containers.length" class="card overflow-hidden">
      <div class="grid gap-8 p-8 md:grid-cols-[1fr_auto] md:items-center md:p-10">
        <div>
          <h2 class="font-display text-xl font-semibold">Start with your first container</h2>
          <ol class="mt-4 space-y-3 text-sm text-muted">
            <li class="flex gap-3"><span class="mono text-signal">01</span><span>Create a container and pick the region nearest your visitors.</span></li>
            <li class="flex gap-3"><span class="mono text-signal">02</span><span>Point a subdomain like <span class="mono text-fg">data.yoursite.com</span> at it with one CNAME.</span></li>
            <li class="flex gap-3"><span class="mono text-signal">03</span><span>Paste the config string from your GTM server container.</span></li>
          </ol>
          <p class="mt-4 text-xs text-faint">Steps 2 and 3 can happen in any order. Your domain verifies even before the config exists.</p>
        </div>
        <NuxtLink v-if="auth.canManageInfra" to="/app/containers/new" class="btn-primary">Create container</NuxtLink>
        <p v-else class="text-sm text-muted">Ask an admin or developer to create one.</p>
      </div>
    </div>

    <template v-else>
      <AppUsageCharts v-if="auth.workspace" :workspace-id="auth.workspace.id" :containers="containers" class="mb-6" @stale="load">
        <template v-if="pool" #quota><AppQuotaCard :usage="pool" /></template>
      </AppUsageCharts>

      <div class="card overflow-hidden">
        <div class="hidden grid-cols-[minmax(0,2fr)_120px_minmax(0,1fr)_90px_minmax(0,1.4fr)] gap-4 border-b border-line bg-surface-2/70 px-5 py-3 md:grid">
          <span class="th-label">Name</span><span class="th-label">Status</span><span class="th-label">GTM container</span><span class="th-label">Custom domains</span><span class="th-label">Requests this month</span>
        </div>
        <div
          v-for="c in containers" :key="c.id"
          class="row-hover group relative grid grid-cols-1 gap-3 border-b border-line px-5 py-4 transition-colors last:border-0 md:grid-cols-[minmax(0,2fr)_120px_minmax(0,1fr)_90px_minmax(0,1.4fr)] md:items-center md:gap-4"
        >
          <div class="flex min-w-0 items-center gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-signal/15 to-signal/0 text-signal">
              <Boxes class="size-[18px]" />
            </span>
            <div class="min-w-0">
              <!-- The name's link covers the whole row; the Upgrade link sits above it. -->
              <NuxtLink :to="`/app/containers/${c.id}`" class="block truncate text-sm font-semibold after:absolute after:inset-0 group-hover:text-signal">{{ c.name }}</NuxtLink>
              <p class="mono truncate text-xs text-faint">{{ c.public_id }} · {{ c.region?.name }} · {{ c.plan?.name }}</p>
              <NuxtLink v-if="auth.canManageBilling && c.plan?.code === 'free'" :to="{ path: '/app/billing', query: { upgrade: '1' } }" class="relative z-10 mt-0.5 inline-block text-xs font-medium text-signal hover:underline" data-testid="row-upgrade">Upgrade plan</NuxtLink>
            </div>
          </div>
          <div><UiStatusBadge :status="c.status" /></div>
          <p class="mono truncate text-xs text-muted">{{ c.gtm_container_id ?? 'No config yet' }}</p>
          <p class="text-sm text-muted"><span class="md:hidden">Custom domains: </span>{{ c.domains_count ?? 0 }}</p>
          <p class="text-sm text-muted" data-testid="row-requests"><span class="font-medium text-fg">{{ fmtCount(c.usage?.container_requests ?? 0) }}</span><span class="md:hidden"> requests this month</span></p>
        </div>
      </div>
    </template>
  </div>
</template>
