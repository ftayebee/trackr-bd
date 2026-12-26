<script setup lang="ts">
import { Activity, Boxes, Globe, Plus } from 'lucide-vue-next'
import type { Container } from '~/utils/types'
import { awaitingDns, moveInFlight, moveMessage, pollDelay, regionRetired, runningHint } from '~/utils/container-moves'
import { accountUsage } from '~/utils/usage'
import { fmtCount, shortDay } from '~/utils/usage-charts'

definePageMeta({ layout: 'dashboard', middleware: 'auth' })
useSeoMeta({ title: 'Containers · Trackr' })

// The table's columns, for its header and its rows. The GTM container's column needs a wide screen (xl).
const COLS = 'md:grid-cols-[minmax(0,1fr)_110px_80px_90px_152px] xl:grid-cols-[minmax(0,2fr)_110px_minmax(0,1fr)_80px_minmax(0,1fr)_152px]'

const auth = useAuth()
const toast = useToast()
const containers = ref<Container[] | null>(null)
const error = ref('')

// Only the newest load counts: a slow older answer must not undo what an action changed.
let latest = 0
/** `quiet`: a reload in the background, which on failure leaves the list as it is. */
async function load(quiet = false) {
  if (!auth.workspace) return
  const mine = ++latest
  if (!quiet) error.value = ''
  try {
    const { data } = await api<{ data: Container[] }>(`/api/v1/workspaces/${auth.workspace.id}/containers`)
    if (mine !== latest) return
    containers.value = data
    error.value = ''
    // A row's refusal goes once the row has moved on from the state it was refused in.
    for (const c of data) if (errorState[c.id] !== undefined && errorState[c.id] !== stateOf(c)) { delete rowErrors.value[c.id]; delete errorState[c.id] }
  } catch (e) {
    if (mine === latest && !quiet) error.value = toApiError(e).message
  }
}

// Follow a container that is starting or moving; each reload is planned after the last one answered.
const delay = computed(() => pollDelay(containers.value ?? []))
let timer: ReturnType<typeof setTimeout> | undefined
let left = false
function plan() {
  clearTimeout(timer)
  if (delay.value && !left) timer = setTimeout(async () => { await load(true); plan() }, delay.value)
}
watch(delay, plan)
onBeforeUnmount(() => { left = true; clearTimeout(timer) })

// --- pause, resume, change region
/** Containers with an action the server has not answered yet, and each row's last refusal. */
const busy = ref<Record<string, boolean>>({})
const rowErrors = ref<Record<string, string>>({})
/** The state each refused row was in once it had reloaded: its refusal stays until that changes. */
const errorState: Record<string, string> = {}
const stateOf = (c: Container) => `${c.status}/${c.move?.status ?? ''}`
async function act(c: Container, path: 'pause' | 'resume' | 'region', done: (now: Container) => string, body?: { region: string }) {
  if (busy.value[c.id]) return
  busy.value[c.id] = true
  delete rowErrors.value[c.id]
  delete errorState[c.id]
  let refused = false
  try {
    const { data } = await api<{ data: Container }>(`/api/v1/containers/${c.id}/${path}`, { method: 'POST', body })
    containers.value = containers.value?.map(x => x.id === c.id ? { ...x, ...data } : x) ?? null
    toast.ok(done(data))
  } catch (e) {
    rowErrors.value[c.id] = toApiError(e).message
    refused = true
  } finally {
    delete busy.value[c.id]
  }
  // After a refusal too: the row was out of date.
  await load(true)
  const now = containers.value?.find(x => x.id === c.id)
  if (refused && now) errorState[c.id] = stateOf(now)
}
const target = ref<Container | null>(null)
const showPause = ref(false)
const showRegion = ref(false)
const pauseContent = ref<HTMLElement>()
useDialogFocus(showPause, pauseContent)
function confirmPause() {
  if (!showPause.value || !target.value) return // a second click, while the dialog fades out
  showPause.value = false
  const { name } = target.value
  act(target.value, 'pause', () => `${name} is paused`)
}
const resume = (c: Container) => act(c, 'resume', now => now.status === 'awaiting_config' ? `${c.name} needs its GTM config before it can run` : `${c.name} is starting`)
const moveTo = (c: Container, region: string) => act(c, 'region', () => `The move of ${c.name} has started`, { region })
/** Retry leaves the page once the move is queued: the keyboard's place goes to the row's name. */
async function retry(c: Container, ev: Event) {
  const link = (ev.currentTarget as HTMLElement).closest('[data-testid="container-row"]')?.querySelector<HTMLElement>('a')
  await moveTo(c, c.move!.to.code)
  await nextTick()
  if (document.activeElement === document.body) link?.focus()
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
      <UiStatCard label="Running" :value="stats.running" :icon="Activity" tone="sky" :hint="runningHint(containers)" data-testid="stat-running" />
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
            <li class="flex gap-3"><span class="mono text-signal">01</span><span>Create a container and give it a name.</span></li>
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
      <AppUsageCharts v-if="auth.workspace" :workspace-id="auth.workspace.id" :containers="containers" class="mb-6" @stale="load()">
        <template v-if="pool" #quota><AppQuotaCard :usage="pool" /></template>
      </AppUsageCharts>

      <div class="card overflow-hidden">
        <div class="hidden gap-4 border-b border-line bg-surface-2/70 px-5 py-3 md:grid" :class="COLS">
          <span class="th-label">Name</span><span class="th-label">Status</span><span class="th-label hidden xl:block">GTM container</span><span class="th-label">Custom domains</span><span class="th-label">Requests this month</span><span class="th-label md:text-right">Actions</span>
        </div>
        <div
          v-for="c in containers" :key="c.id"
          class="row-hover group relative grid grid-cols-1 gap-3 border-b border-line px-5 py-4 transition-colors last:border-0 md:items-center md:gap-4"
          :class="COLS" data-testid="container-row"
        >
          <div class="flex min-w-0 items-center gap-3">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-signal/15 to-signal/0 text-signal">
              <Boxes class="size-[18px]" />
            </span>
            <div class="min-w-0">
              <!-- The name's link covers the whole row; the Upgrade link and the actions sit above it. -->
              <NuxtLink :to="`/app/containers/${c.id}`" class="block truncate text-sm font-semibold after:absolute after:inset-0 group-hover:text-signal">{{ c.name }}</NuxtLink>
              <p class="mono text-xs text-faint" :class="{ truncate: !regionRetired(c) }">{{ c.public_id }} · <template v-if="regionRetired(c)">{{ c.region?.name }} (retired region) · </template>{{ c.plan?.name }}</p>
              <NuxtLink v-if="auth.canManageBilling && c.plan?.code === 'free'" :to="{ path: '/app/billing', query: { upgrade: '1' } }" class="relative z-10 mt-0.5 inline-block text-xs font-medium text-signal hover:underline" data-testid="row-upgrade">Upgrade plan</NuxtLink>
            </div>
          </div>
          <div><UiStatusBadge :status="c.status" /></div>
          <p class="mono truncate text-xs text-muted md:hidden xl:block">{{ c.gtm_container_id ?? 'No config yet' }}</p>
          <p class="text-sm text-muted"><span class="md:hidden">Custom domains: </span>{{ c.domains_count ?? 0 }}</p>
          <p class="text-sm text-muted" data-testid="row-requests"><span class="font-medium text-fg">{{ fmtCount(c.usage?.container_requests ?? 0) }}</span><span class="md:hidden"> requests this month</span></p>
          <AppContainerActions
            :container="c" :can-manage="auth.canManageInfra" :busy="!!busy[c.id]"
            @pause="target = c; showPause = true" @resume="resume(c)" @region="target = c; showRegion = true"
          />
          <!-- Always in the page, so a change inside it is read out. -->
          <div class="text-sm empty:sr-only md:col-span-full" aria-live="polite">
            <p v-if="c.move" class="flex flex-wrap items-center gap-x-3 gap-y-1" :class="c.move.status === 'failed' ? 'text-bad' : 'text-muted'" data-testid="row-move">
              <span class="inline-flex min-w-0 items-center gap-2"><UiSpinner v-if="moveInFlight(c)" class="shrink-0" />{{ moveMessage(c.move) }}</span>
              <NuxtLink v-if="awaitingDns(c)" :to="`/app/containers/${c.id}`" class="relative z-10 font-medium text-signal hover:underline">See the DNS record</NuxtLink>
              <button
                v-if="c.move.status === 'failed' && c.status === 'paused' && auth.canManageInfra && (regionRetired(c) || awaitingDns(c))" type="button"
                class="btn-ghost relative z-10 h-10 px-3 py-0 text-[13px] text-fg md:h-8" :aria-label="`Retry the move of ${c.name} to ${c.move.to.name}`" :disabled="busy[c.id]"
                @click="retry(c, $event)"
              ><UiSpinner v-if="busy[c.id]" /> Retry</button>
            </p>
            <p v-if="rowErrors[c.id]" role="alert" class="text-bad">{{ rowErrors[c.id] }}</p>
          </div>
        </div>
      </div>

      <UiModal v-model="showPause" :title="`Pause ${target?.name ?? 'container'}?`">
        <div ref="pauseContent" tabindex="-1" class="outline-none">
          <p class="text-sm text-muted">Tracking delivery stops while the container is paused: events sent to its domains are not processed and are not delivered later. Its settings and domains are kept.</p>
          <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-ghost" @click="showPause = false">Cancel</button>
            <button type="button" class="btn-danger" @click="confirmPause">Pause container</button>
          </div>
        </div>
      </UiModal>
      <AppRegionDialog v-model="showRegion" :container="target" @confirm="region => target && moveTo(target, region)" />
    </template>
  </div>
</template>
