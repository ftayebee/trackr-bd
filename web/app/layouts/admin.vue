<script setup lang="ts">
const auth = useAuth()
const route = useRoute()
const mobileNav = ref(false)
watch(() => route.fullPath, () => { mobileNav.value = false })

const nav = [
  { to: '/admin', label: 'Overview', icon: 'M4 13h6V4H4v9Zm10 7h6V4h-6v16ZM4 20h6v-3H4v3Z', exact: true },
  { to: '/admin/customers', label: 'Customers', icon: 'M3 21V8l9-5 9 5v13M9 21v-7h6v7' },
  { to: '/admin/users', label: 'Users', icon: 'M16 11a4 4 0 1 0-8 0m12 9a8 8 0 0 0-16 0' },
  { to: '/admin/containers', label: 'Containers', icon: 'M4 6h16M4 12h16M4 18h10' },
  { to: '/admin/domains', label: 'Domains', icon: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm-9-9h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3Z' },
  { to: '/admin/subscriptions', label: 'Subscriptions', icon: 'M4 12a8 8 0 0 1 14-5.3M20 12a8 8 0 0 1-14 5.3M18 3v4h-4M6 21v-4h4' },
  { to: '/admin/invoices', label: 'Invoices', icon: 'M7 3h10v18l-2.5-1.5L12 21l-2.5-1.5L7 21V3Zm3 5h4m-4 4h4' },
  { to: '/admin/plans', label: 'Plans', icon: 'M4 7h16v4H4zM6 11v9h12v-9M12 7v13' },
  { to: '/admin/notifications', label: 'Notifications', icon: 'M6 16V11a6 6 0 1 1 12 0v5l2 2H4l2-2Zm4 4h4' },
  { to: '/admin/settings', label: 'Settings', icon: 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0M14 4v4M8 10v4M16 16v4' },
  { to: '/admin/audit', label: 'Audit log', icon: 'M3 12h4l3 7 4-14 3 7h4' },
]
function active(item: typeof nav[number]) {
  return item.exact ? route.path === item.to : route.path.startsWith(item.to)
}
</script>

<template>
  <div class="min-h-dvh bg-ink lg:grid lg:grid-cols-[248px_1fr]">
    <!-- Sidebar -->
    <aside
      class="fixed inset-y-0 left-0 z-40 flex w-[248px] flex-col border-r border-line bg-ink-2 transition-transform lg:sticky lg:top-0 lg:h-dvh lg:self-start lg:translate-x-0"
      :class="mobileNav ? 'translate-x-0' : '-translate-x-full'"
    >
      <NuxtLink to="/admin" class="flex h-16 items-center gap-2.5 px-5">
        <AppLogo class="h-7 w-7" />
        <span class="font-display text-lg font-semibold tracking-tight">Trackr</span>
        <span class="rounded-full bg-warn/10 px-2 py-0.5 text-[11px] font-medium uppercase tracking-wide text-warn ring-1 ring-warn/25">Admin</span>
      </NuxtLink>
      <div class="px-3">
        <NuxtLink to="/app" class="flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm text-muted hover:bg-surface hover:text-fg">
          <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M15 18l-6-6 6-6" /></svg>
          Back to the dashboard
        </NuxtLink>
      </div>
      <nav class="mt-4 flex-1 space-y-0.5 px-3" aria-label="Admin">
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
        <span class="font-display font-semibold">Trackr admin</span>
      </header>
      <main class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-8 lg:py-10">
        <slot />
      </main>
    </div>
  </div>
</template>
