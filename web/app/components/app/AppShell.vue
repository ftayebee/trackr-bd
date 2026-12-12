<script setup lang="ts">
/**
 * The console frame shared by the dashboard and the admin area: a quiet sidebar with grouped
 * navigation, a top bar with the page trail and the theme switch, and the page itself.
 */
export interface ShellNavItem { to: string, label: string, icon: string, exact?: boolean, match?: (path: string) => boolean }
export interface ShellNavSection { label?: string, items: ShellNavItem[] }

const props = defineProps<{ home: string, area?: string, sections: ShellNavSection[], wide?: boolean }>()

const auth = useAuth()
const route = useRoute()
const mobileNav = ref(false)
watch(() => route.fullPath, () => { mobileNav.value = false; userMenu.value = false })

function isActive(item: ShellNavItem) {
  if (item.match) return item.match(route.path)
  return item.exact ? route.path === item.to : route.path === item.to || route.path.startsWith(`${item.to}/`)
}
const current = computed(() => {
  for (const s of props.sections) {
    const item = s.items.find(isActive)
    if (item) return { section: s.label, item }
  }
  return null
})
const isDetail = computed(() => !!current.value && route.path !== current.value.item.to)
const detailLabel = computed(() => route.path.endsWith('/new') ? 'New' : 'Details')

const userMenu = ref(false)
const userRoot = ref<HTMLElement>()
onClickOutside(userRoot, () => { userMenu.value = false })
const initials = computed(() => (auth.user?.name ?? '?').split(/\s+/).map(p => p[0]).slice(0, 2).join('').toUpperCase())
</script>

<template>
  <div class="min-h-dvh bg-ink lg:grid lg:grid-cols-[244px_1fr]">
    <aside
      class="fixed inset-y-0 left-0 z-40 flex w-[244px] flex-col border-r border-line bg-sidebar transition-transform lg:sticky lg:top-0 lg:h-dvh lg:self-start lg:translate-x-0"
      :class="mobileNav ? 'translate-x-0' : '-translate-x-full'"
    >
      <div class="flex h-14 shrink-0 items-center gap-2 px-4">
        <NuxtLink :to="home" class="flex items-center gap-2">
          <AppLogo class="h-6 w-6" />
          <span class="text-[15px] font-semibold tracking-tight">Trackr</span>
        </NuxtLink>
        <span v-if="area" class="rounded-md bg-surface-2 px-1.5 py-0.5 text-[11px] font-medium text-muted ring-1 ring-line">{{ area }}</span>
      </div>

      <div v-if="$slots['sidebar-top']" class="px-3 pb-2">
        <slot name="sidebar-top" />
      </div>

      <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-2" :aria-label="area ?? 'Main'">
        <div v-for="(s, i) in sections" :key="i">
          <p v-if="s.label" class="mb-1 px-2 text-[11px] font-medium text-faint">{{ s.label }}</p>
          <div class="space-y-px">
            <NuxtLink
              v-for="item in s.items" :key="item.to" :to="item.to"
              class="group flex h-8 items-center gap-2.5 rounded-md px-2 text-[13.5px] transition-colors"
              :class="isActive(item) ? 'bg-surface-2 font-medium text-fg' : 'text-muted hover:bg-surface-2/70 hover:text-fg'"
              :aria-current="isActive(item) ? 'page' : undefined"
            >
              <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" :class="isActive(item) ? 'text-fg' : 'text-faint group-hover:text-muted'" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path :d="item.icon" /></svg>
              {{ item.label }}
            </NuxtLink>
          </div>
        </div>
      </nav>

      <div class="shrink-0 space-y-1 border-t border-line p-3">
        <slot name="sidebar-bottom" />
        <div ref="userRoot" class="relative">
          <button
            class="flex w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-left transition-colors hover:bg-surface-2"
            :aria-expanded="userMenu" aria-haspopup="menu" @click="userMenu = !userMenu"
          >
            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-fg text-[11px] font-semibold text-ink">{{ initials }}</span>
            <span class="min-w-0 flex-1">
              <span class="block truncate text-[13px] font-medium">{{ auth.user?.name }}</span>
              <span class="block truncate text-[11.5px] text-faint">{{ auth.user?.email }}</span>
            </span>
            <svg viewBox="0 0 20 20" class="h-4 w-4 shrink-0 text-faint" fill="currentColor"><path d="M10 3 6 7h8l-4-4Zm0 14 4-4H6l4 4Z" /></svg>
          </button>
          <div v-if="userMenu" class="pop absolute inset-x-0 bottom-full z-50 mb-1.5 p-1" role="menu">
            <div class="flex items-center justify-between gap-2 px-2 py-1.5">
              <span class="text-[13px] text-muted">Theme</span>
              <UiThemeSwitch />
            </div>
            <div class="my-1 h-px bg-line" />
            <NuxtLink to="/app/settings" class="flex items-center gap-2 rounded-md px-2 py-1.5 text-[13px] hover:bg-surface-2" role="menuitem">Account settings</NuxtLink>
            <NuxtLink v-if="auth.user?.is_admin && area !== 'Admin'" to="/admin" class="flex items-center gap-2 rounded-md px-2 py-1.5 text-[13px] hover:bg-surface-2" role="menuitem">Admin console</NuxtLink>
            <NuxtLink v-if="area === 'Admin'" to="/app" class="flex items-center gap-2 rounded-md px-2 py-1.5 text-[13px] hover:bg-surface-2" role="menuitem">Customer dashboard</NuxtLink>
            <div class="my-1 h-px bg-line" />
            <button class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-[13px] text-bad hover:bg-surface-2" role="menuitem" @click="auth.logout()">Sign out</button>
          </div>
        </div>
      </div>
    </aside>
    <div v-if="mobileNav" class="backdrop fixed inset-0 z-30 lg:hidden" @click="mobileNav = false" />

    <div class="min-w-0">
      <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-line bg-ink/85 px-4 backdrop-blur sm:px-6">
        <button class="-ml-1 rounded-md p-1.5 text-muted hover:bg-surface-2 hover:text-fg lg:hidden" aria-label="Open menu" @click="mobileNav = true">
          <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
        </button>
        <nav class="flex min-w-0 items-center gap-1.5 text-[13px]" aria-label="Breadcrumb">
          <span v-if="area" class="hidden text-faint sm:inline">{{ area }}</span>
          <svg v-if="area && current" viewBox="0 0 20 20" class="hidden h-3.5 w-3.5 shrink-0 text-line-2 sm:block" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m8 5 5 5-5 5" /></svg>
          <template v-if="current">
            <NuxtLink v-if="isDetail" :to="current.item.to" class="truncate text-muted hover:text-fg">{{ current.item.label }}</NuxtLink>
            <span v-else class="truncate font-medium text-fg">{{ current.item.label }}</span>
          </template>
          <template v-if="isDetail">
            <svg viewBox="0 0 20 20" class="h-3.5 w-3.5 shrink-0 text-line-2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m8 5 5 5-5 5" /></svg>
            <span class="truncate font-medium text-fg">{{ detailLabel }}</span>
          </template>
        </nav>
        <div class="ml-auto flex items-center gap-2">
          <slot name="topbar" />
          <UiThemeSwitch />
        </div>
      </header>
      <main class="mx-auto w-full px-4 py-8 sm:px-8" :class="wide ? 'max-w-7xl' : 'max-w-6xl'">
        <slot name="banners" />
        <slot />
      </main>
    </div>
  </div>
</template>
