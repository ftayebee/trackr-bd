<script setup lang="ts">
const auth = useAuth()
const route = useRoute()
const platform = usePlatform()
onMounted(() => platform.load())
const mobileNav = ref(false)
watch(() => route.fullPath, () => { mobileNav.value = false })

const allNav = [
  { to: '/app', label: 'Containers', icon: 'M4 6h16M4 12h16M4 18h10', exact: true },
  { to: '/app/team', label: 'Team', icon: 'M16 11a4 4 0 1 0-8 0m12 9a8 8 0 0 0-16 0' },
  { to: '/app/billing', label: 'Billing', icon: 'M3 7h18v10H3zM3 11h18M7 15h3', billing: true },
  { to: '/app/activity', label: 'Activity', icon: 'M3 12h4l3 7 4-14 3 7h4' },
  { to: '/app/settings', label: 'Account', icon: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm7.4-3a7.4 7.4 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7.5 7.5 0 0 0-2-1.2L14.5 2h-5l-.4 2.6a7.5 7.5 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7.4 7.4 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7.5 7.5 0 0 0 2 1.2l.4 2.6h5l.4-2.6a7.5 7.5 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2Z' },
]
const nav = computed(() => allNav.filter(i => !i.billing || auth.canManageBilling))
function active(item: typeof allNav[number]) {
  return item.exact ? route.path === item.to || route.path.startsWith('/app/containers') : route.path.startsWith(item.to)
}
</script>

<template>
  <div class="min-h-dvh bg-ink lg:grid lg:grid-cols-[248px_1fr]">
    <!-- Sidebar -->
    <aside
      class="fixed inset-y-0 left-0 z-40 flex w-[248px] flex-col border-r border-line bg-ink-2 transition-transform lg:sticky lg:top-0 lg:h-dvh lg:self-start lg:translate-x-0"
      :class="mobileNav ? 'translate-x-0' : '-translate-x-full'"
    >
      <NuxtLink to="/app" class="flex h-16 items-center gap-2.5 px-5">
        <AppLogo class="h-7 w-7" />
        <span class="font-display text-lg font-semibold tracking-tight">Trackr</span>
      </NuxtLink>
      <div class="px-3">
        <AppWorkspaceSwitcher />
      </div>
      <nav class="mt-4 flex-1 space-y-0.5 px-3" aria-label="Main">
        <NuxtLink
          v-for="item in nav" :key="item.to" :to="item.to"
          class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition"
          :class="active(item) ? 'bg-surface-2 text-fg' : 'text-muted hover:bg-surface hover:text-fg'"
        >
          <svg viewBox="0 0 24 24" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path :d="item.icon" /></svg>
          {{ item.label }}
          <span v-if="active(item)" class="ml-auto h-1.5 w-1.5 rounded-full bg-signal" />
        </NuxtLink>
      </nav>
      <div v-if="auth.user?.is_admin" class="px-3 pb-2">
        <NuxtLink to="/admin" class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-muted transition hover:bg-surface hover:text-fg">
          <svg viewBox="0 0 24 24" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 4v5c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V7l8-4Z" /></svg>
          Admin
        </NuxtLink>
      </div>
      <div class="border-t border-line p-3">
        <div class="flex items-center gap-3 rounded-lg px-2 py-2">
          <div class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-surface-2 text-xs font-semibold text-signal">
            {{ auth.user?.name?.slice(0, 1).toUpperCase() }}
          </div>
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm">{{ auth.user?.name }}</p>
            <p class="truncate text-xs text-faint">{{ auth.user?.email }}</p>
          </div>
          <button class="rounded-md p-1.5 text-muted hover:bg-surface-2 hover:text-fg" title="Sign out" aria-label="Sign out" @click="auth.logout()">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H3" /></svg>
          </button>
        </div>
      </div>
    </aside>
    <div v-if="mobileNav" class="fixed inset-0 z-30 bg-black/60 lg:hidden" @click="mobileNav = false" />

    <!-- Main -->
    <div class="min-w-0">
      <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-line bg-ink/80 px-4 backdrop-blur lg:hidden">
        <button class="rounded-md p-2 text-muted hover:text-fg" aria-label="Open menu" @click="mobileNav = true">
          <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
        </button>
        <AppLogo class="h-6 w-6" />
        <span class="font-display font-semibold">Trackr</span>
      </header>
      <main class="mx-auto w-full max-w-6xl px-4 py-8 sm:px-8 lg:py-10">
        <div v-if="platform.info.value?.maintenance.enabled && platform.info.value.maintenance.message" class="mb-6 rounded-xl border border-warn/30 bg-warn/10 px-4 py-3 text-sm text-warn" role="status">
          {{ platform.info.value.maintenance.message }}
        </div>
        <div v-if="auth.workspace?.suspended" class="mb-6 rounded-xl border border-bad/30 bg-bad/10 px-4 py-3 text-sm text-bad" role="alert">
          <p class="font-medium">This workspace is suspended.</p>
          <p class="mt-0.5 text-bad/90">{{ auth.workspace.suspended_reason }} Your containers are stopped and changes are turned off. Contact support to restore it.</p>
        </div>
        <slot />
      </main>
    </div>
  </div>
</template>
