<script setup lang="ts">
import type { ShellNavSection } from '~/components/app/AppShell.vue'

const auth = useAuth()
const platform = usePlatform()
onMounted(() => platform.load())

const sections = computed<ShellNavSection[]>(() => [
  {
    items: [
      { to: '/app', label: 'Containers', icon: 'M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9ZM3 7.5l9 4.5 9-4.5M12 12v9', match: p => p === '/app' || p.startsWith('/app/containers') },
      { to: '/app/activity', label: 'Activity', icon: 'M3 12h4l3 7 4-14 3 7h4' },
    ],
  },
  {
    label: 'Workspace',
    items: [
      { to: '/app/team', label: 'Team', icon: 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM22 19v-1a4 4 0 0 0-3-3.9M16 3.1a3.5 3.5 0 0 1 0 6.8' },
      ...(auth.canManageBilling ? [{ to: '/app/billing', label: 'Billing', icon: 'M2.5 6.5h19v11h-19zM2.5 10.5h19M6 14.5h3' }] : []),
      { to: '/app/settings', label: 'Account', icon: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM4 21a8 8 0 0 1 16 0' },
    ],
  },
])
</script>

<template>
  <AppShell home="/app" :sections="sections">
    <template #sidebar-top>
      <AppWorkspaceSwitcher />
    </template>
    <template #sidebar-bottom>
      <NuxtLink v-if="auth.user?.is_admin" to="/admin" class="flex h-8 items-center gap-2.5 rounded-md px-2 text-[13.5px] text-muted transition-colors hover:bg-surface-2 hover:text-fg">
        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0 text-faint" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 4v5c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V7l8-4Z" /></svg>
        Admin console
      </NuxtLink>
    </template>
    <template #banners>
      <div v-if="platform.info.value?.maintenance.enabled && platform.info.value.maintenance.message" class="mb-6 rounded-lg border border-warn/30 bg-warn/10 px-4 py-3 text-sm text-warn" role="status">
        {{ platform.info.value.maintenance.message }}
      </div>
      <div v-if="auth.workspace?.suspended" class="mb-6 rounded-lg border border-bad/30 bg-bad/10 px-4 py-3 text-sm text-bad" role="alert">
        <p class="font-medium">This workspace is suspended.</p>
        <p class="mt-0.5 text-bad/90">{{ auth.workspace.suspended_reason }} Your containers are stopped and changes are turned off. Contact support to restore it.</p>
      </div>
    </template>
    <slot />
  </AppShell>
</template>
