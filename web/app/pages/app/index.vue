<script setup lang="ts">
import type { Container } from '~/utils/types'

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
watch(() => auth.workspace?.id, () => { containers.value = null; load() }, { immediate: true })
</script>

<template>
  <div>
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="label">{{ auth.workspace?.name }}</p>
        <h1 class="page-title">Containers</h1>
        <p class="mt-1 text-sm text-muted">Each container runs one server-side GTM setup on its own first-party domain.</p>
      </div>
      <NuxtLink v-if="auth.canManageInfra" to="/app/containers/new" class="btn-primary">
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14" /></svg>
        New container
      </NuxtLink>
    </div>

    <p v-if="error" class="mt-8 text-sm text-bad">{{ error }}</p>

    <div v-else-if="!containers" class="card mt-8 divide-y divide-line">
      <div v-for="i in 3" :key="i" class="flex items-center gap-3 px-5 py-4">
        <div class="h-8 w-8 animate-pulse rounded-md bg-surface-2" />
        <div class="h-3 w-48 animate-pulse rounded bg-surface-2" />
      </div>
    </div>

    <div v-else-if="!containers.length" class="card mt-8 overflow-hidden">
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

    <div v-else class="card mt-8 overflow-hidden">
      <div class="hidden grid-cols-[minmax(0,2fr)_120px_minmax(0,1fr)_90px_minmax(0,1.4fr)] gap-4 border-b border-line px-5 py-2.5 text-xs font-medium text-faint md:grid">
        <span>Name</span><span>Status</span><span>GTM container</span><span>Domains</span><span>Requests this month</span>
      </div>
      <NuxtLink
        v-for="c in containers" :key="c.id" :to="`/app/containers/${c.id}`"
        class="group grid grid-cols-1 gap-3 border-b border-line px-5 py-4 transition-colors last:border-0 hover:bg-surface-2/60 md:grid-cols-[minmax(0,2fr)_120px_minmax(0,1fr)_90px_minmax(0,1.4fr)] md:items-center md:gap-4"
      >
        <div class="flex min-w-0 items-center gap-3">
          <span class="grid h-8 w-8 shrink-0 place-items-center rounded-md border border-line bg-surface-2 text-faint">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9ZM3 7.5l9 4.5 9-4.5M12 12v9" /></svg>
          </span>
          <div class="min-w-0">
            <p class="truncate text-sm font-medium">{{ c.name }}</p>
            <p class="mono truncate text-xs text-faint">{{ c.public_id }} · {{ c.region?.name }} · {{ c.plan?.name }}</p>
          </div>
        </div>
        <div><UiStatusBadge :status="c.status" /></div>
        <p class="mono truncate text-xs text-muted">{{ c.gtm_container_id ?? 'No config yet' }}</p>
        <p class="text-sm text-muted"><span class="md:hidden">Domains: </span>{{ c.domains_count ?? 0 }}</p>
        <AppUsageMeter v-if="c.usage" :usage="c.usage" compact />
        <p v-else class="text-xs text-faint">{{ fmtNumber(c.plan?.request_limit ?? 0) }} / month</p>
      </NuxtLink>
    </div>
  </div>
</template>
