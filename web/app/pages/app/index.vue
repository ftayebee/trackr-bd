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
        <h1 class="font-display text-3xl font-semibold tracking-tight">Containers</h1>
        <p class="mt-1 text-sm text-muted">Each container runs one server-side GTM setup on its own first-party domain.</p>
      </div>
      <NuxtLink v-if="auth.canManageInfra" to="/app/containers/new" class="btn-primary">
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14" /></svg>
        New container
      </NuxtLink>
    </div>

    <p v-if="error" class="mt-8 text-sm text-bad">{{ error }}</p>

    <div v-else-if="!containers" class="mt-8 grid gap-4 md:grid-cols-2">
      <div v-for="i in 2" :key="i" class="card h-40 animate-pulse" />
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

    <div v-else class="mt-8 grid gap-4 md:grid-cols-2">
      <NuxtLink
        v-for="c in containers" :key="c.id" :to="`/app/containers/${c.id}`"
        class="card group block p-5 transition hover:border-line-2 hover:bg-surface-2/40"
      >
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <h2 class="truncate font-display text-lg font-semibold group-hover:text-signal">{{ c.name }}</h2>
            <p class="mono mt-0.5 text-xs text-faint">{{ c.public_id }} · {{ c.region?.name }}</p>
          </div>
          <UiStatusBadge :status="c.status" />
        </div>
        <dl class="mt-5 grid grid-cols-3 gap-3 border-t border-line pt-4 text-xs">
          <div>
            <dt class="text-faint">GTM</dt>
            <dd class="mono mt-0.5 truncate">{{ c.gtm_container_id ?? '—' }}</dd>
          </div>
          <div>
            <dt class="text-faint">Domains</dt>
            <dd class="mono mt-0.5">{{ c.domains_count ?? 0 }}</dd>
          </div>
          <div>
            <dt class="text-faint">Plan</dt>
            <dd class="mt-0.5">{{ c.plan?.name }} · {{ fmtNumber(c.plan?.request_limit ?? 0) }}</dd>
          </div>
        </dl>
      </NuxtLink>
    </div>
  </div>
</template>
