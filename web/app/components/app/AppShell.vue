<script setup lang="ts">
/**
 * The console frame shared by the dashboard and the admin area: a navy sidebar (the logo's navy) with
 * collapsible groups, a top bar with the page trail, search, tools and the user menu, and the page.
 */
import type { Component } from 'vue'
import { ChevronDown, ChevronsLeft, KeyRound, LayoutDashboard, LogOut, Menu, Moon, Search, ShieldCheck, Sun, UserRound } from 'lucide-vue-next'

export interface ShellNavItem { to: string, label: string, icon: Component, exact?: boolean, match?: (path: string) => boolean }
export interface ShellNavSection { label?: string, icon?: Component, items: ShellNavItem[] }

const props = defineProps<{ home: string, area?: string, subtitle: string, sections: ShellNavSection[], wide?: boolean }>()

const auth = useAuth()
const route = useRoute()
const theme = useTheme()

const mobileNav = ref(false)
const collapsed = ref(false)
const userMenu = ref(false)
const search = ref(false)
watch(() => route.fullPath, () => { mobileNav.value = false; userMenu.value = false })

onMounted(() => {
  try { collapsed.value = localStorage.getItem('trackr-sidebar') === 'rail' } catch {}
})
function toggleRail() {
  collapsed.value = !collapsed.value
  try { localStorage.setItem('trackr-sidebar', collapsed.value ? 'rail' : 'full') } catch {}
}

function isActive(item: ShellNavItem) {
  if (item.match) return item.match(route.path)
  return item.exact ? route.path === item.to : route.path === item.to || route.path.startsWith(`${item.to}/`)
}
const sectionActive = (s: ShellNavSection) => s.items.some(isActive)

/** Labelled sections are accordions; the one holding this page opens itself. */
const open = ref<Record<string, boolean>>({})
watch(() => route.path, () => {
  for (const s of props.sections) if (s.label && sectionActive(s)) open.value[s.label] = true
}, { immediate: true })
function toggleSection(label: string) {
  if (collapsed.value) { collapsed.value = false; open.value[label] = true; return }
  open.value[label] = !open.value[label]
}
const sectionShowsActive = (s: ShellNavSection) => sectionActive(s) && (collapsed.value || !open.value[s.label!])

const crumbs = computed(() => {
  for (const s of props.sections) {
    const item = s.items.find(isActive)
    if (!item) continue
    const trail = [s.label, item.label].filter(Boolean) as string[]
    if (route.path !== item.to) trail.push(route.path.endsWith('/new') ? 'New' : 'Details')
    return trail
  }
  return [] as string[]
})

const userRoot = ref<HTMLElement>()
onClickOutside(userRoot, () => { userMenu.value = false })
const initials = computed(() => (auth.user?.name ?? '?').split(/\s+/).map(p => p[0]).slice(0, 2).join('').toUpperCase())

const paletteItems = computed(() => props.sections.flatMap(s => s.items.map(i => ({ ...i, group: s.label ?? props.area ?? 'Dashboard' }))))

function onKey(e: KeyboardEvent) {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); search.value = !search.value }
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))

const ACTIVE = 'bg-white/15 text-white ring-1 ring-inset ring-white/20 shadow-sm'
</script>

<template>
  <div class="flex min-h-dvh bg-ink">
    <!-- Sidebar -->
    <aside
      class="sidebar fixed inset-y-0 left-0 z-50 flex w-[272px] flex-col overflow-hidden border-r border-white/10 text-brand-50 transition-[transform,width] duration-300 ease-out lg:sticky lg:top-0 lg:h-dvh lg:translate-x-0"
      :class="[mobileNav ? 'translate-x-0' : '-translate-x-full', collapsed && 'lg:w-[76px]']"
    >
      <div class="pointer-events-none absolute -left-20 -top-24 size-72 rounded-full bg-accent/15 blur-3xl" />
      <div class="pointer-events-none absolute -right-16 bottom-10 size-56 rounded-full bg-brand-300/10 blur-3xl" />
      <div class="grain pointer-events-none absolute inset-0" />

      <NuxtLink :to="home" class="relative flex h-16 shrink-0 items-center gap-3 px-5">
        <!-- The sidebar is navy in both themes: the mark, then the light wordmark, which fades out when collapsed. -->
        <AppBrandLogo part="icon" :height="36" eager alt="" class="relative shrink-0" />
        <span class="min-w-0 transition-opacity duration-200" :class="collapsed && 'lg:pointer-events-none lg:opacity-0'">
          <AppBrandLogo part="wordmark" tone="light" :height="18" eager />
          <span class="mt-1 block text-[11px] font-medium text-brand-200">{{ subtitle }}</span>
        </span>
      </NuxtLink>

      <nav class="relative flex-1 overflow-y-auto overflow-x-hidden px-3 pb-4 pt-1" :aria-label="area ?? 'Main'">
        <template v-for="s in sections" :key="s.label ?? 'top'">
          <!-- Plain links -->
          <template v-if="!s.label">
            <NuxtLink
              v-for="item in s.items" :key="item.to" :to="item.to" :title="collapsed ? item.label : undefined"
              :aria-current="isActive(item) ? 'page' : undefined"
              class="relative mb-0.5 flex h-10 items-center gap-3 rounded-xl px-3 text-[13.5px] font-medium transition-colors"
              :class="isActive(item) ? ACTIVE : 'text-brand-50/80 hover:bg-white/10 hover:text-white'"
            >
              <span v-if="isActive(item)" class="absolute -left-3 top-1/2 h-5 w-1 -translate-y-1/2 rounded-r-full bg-accent shadow-[0_0_12px_rgb(167_241_1/.7)]" />
              <component :is="item.icon" class="size-[18px] shrink-0" />
              <span class="truncate transition-opacity" :class="collapsed && 'lg:opacity-0'">{{ item.label }}</span>
            </NuxtLink>
          </template>

          <!-- Group -->
          <div v-else class="mb-0.5">
            <button
              class="relative flex h-10 w-full items-center gap-3 rounded-xl px-3 text-[13.5px] font-medium transition-colors"
              :class="sectionShowsActive(s) ? ACTIVE : sectionActive(s) ? 'text-white hover:bg-white/10' : 'text-brand-50/80 hover:bg-white/10 hover:text-white'"
              :title="collapsed ? s.label : undefined" :aria-expanded="!!open[s.label!]" @click="toggleSection(s.label!)"
            >
              <span v-if="sectionShowsActive(s)" class="absolute -left-3 top-1/2 h-5 w-1 -translate-y-1/2 rounded-r-full bg-accent shadow-[0_0_12px_rgb(167_241_1/.7)]" />
              <component :is="s.icon ?? s.items[0]!.icon" class="size-[18px] shrink-0" />
              <span class="flex-1 truncate text-left transition-opacity" :class="collapsed && 'lg:opacity-0'">{{ s.label }}</span>
              <ChevronDown class="size-4 shrink-0 transition-transform duration-300" :class="[open[s.label!] && 'rotate-180', collapsed && 'lg:opacity-0']" />
            </button>
            <div class="accordion grid transition-[grid-template-rows,opacity] duration-300 ease-out" :class="open[s.label!] && !collapsed ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'">
              <div class="overflow-hidden">
                <div class="relative ml-[21px] border-l border-white/15 py-1 pl-3">
                  <NuxtLink
                    v-for="item in s.items" :key="item.to" :to="item.to" :aria-current="isActive(item) ? 'page' : undefined"
                    :tabindex="open[s.label!] && !collapsed ? undefined : -1"
                    class="relative flex h-9 items-center gap-2 rounded-lg px-3 text-[13px] transition-colors"
                    :class="isActive(item) ? `${ACTIVE} font-semibold` : 'text-brand-50/75 hover:bg-white/10 hover:text-white'"
                  >
                    <span v-if="isActive(item)" class="absolute -left-[13px] top-1/2 h-4 w-0.5 -translate-y-1/2 rounded-full bg-accent" />
                    <span class="flex-1 truncate">{{ item.label }}</span>
                  </NuxtLink>
                </div>
              </div>
            </div>
          </div>
        </template>
      </nav>

      <div class="relative shrink-0 space-y-0.5 border-t border-white/10 p-3">
        <slot name="sidebar-bottom" :collapsed="collapsed" />
        <button class="hidden h-10 w-full items-center gap-3 rounded-xl px-3 text-[13px] text-brand-50/75 transition hover:bg-white/10 hover:text-white lg:flex" @click="toggleRail">
          <ChevronsLeft class="size-[18px] shrink-0 transition-transform duration-500" :class="collapsed && 'rotate-180'" />
          <span class="truncate transition-opacity" :class="collapsed && 'opacity-0'">Collapse sidebar</span>
        </button>
      </div>
    </aside>
    <div v-if="mobileNav" class="fixed inset-0 z-40 bg-slate-950/40 backdrop-blur-sm lg:hidden" @click="mobileNav = false" />

    <!-- Main column -->
    <div class="flex min-w-0 flex-1 flex-col">
      <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-line bg-ink/80 px-4 backdrop-blur-xl sm:px-6">
        <button class="-ml-1 rounded-lg p-2 text-muted hover:bg-surface-2 lg:hidden" aria-label="Open menu" @click="mobileNav = true">
          <Menu class="size-5" />
        </button>

        <nav class="hidden min-w-0 max-w-[18rem] shrink items-center gap-2 text-sm lg:flex" aria-label="Breadcrumb">
          <template v-for="(c, i) in crumbs" :key="c">
            <span v-if="i" class="shrink-0 text-line-2">/</span>
            <span class="min-w-0 truncate" :class="i === crumbs.length - 1 ? 'font-semibold text-fg' : 'text-muted'">{{ c }}</span>
          </template>
        </nav>

        <button
          class="group flex h-10 min-w-0 flex-1 items-center gap-2.5 rounded-xl border border-line-2 bg-surface px-3 text-sm text-faint shadow-xs transition hover:border-faint/60 sm:max-w-md lg:ml-4"
          aria-label="Search pages" @click="search = true"
        >
          <Search class="size-4 shrink-0 transition-colors group-hover:text-signal" />
          <span class="min-w-0 flex-1 truncate text-left">Search pages…</span>
          <kbd class="hidden shrink-0 rounded-md border border-line-2 bg-surface-2 px-1.5 py-0.5 font-sans text-[11px] font-semibold text-muted xl:inline">Ctrl K</kbd>
        </button>

        <div class="ml-auto flex shrink-0 items-center gap-1.5">
          <slot name="topbar" />
          <AppHelpMenu />
          <button
            class="grid size-10 place-items-center rounded-xl text-muted transition-colors hover:bg-surface-2 hover:text-fg"
            :aria-label="theme.resolved.value === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
            :title="theme.resolved.value === 'dark' ? 'Light theme' : 'Dark theme'"
            @click="theme.set(theme.resolved.value === 'dark' ? 'light' : 'dark')"
          >
            <component :is="theme.resolved.value === 'dark' ? Sun : Moon" class="size-[19px]" />
          </button>

          <div ref="userRoot" class="relative">
            <button class="flex h-10 items-center gap-2.5 rounded-xl pl-1 pr-2 transition-colors hover:bg-surface-2" :aria-expanded="userMenu" aria-haspopup="menu" @click="userMenu = !userMenu">
              <span class="grid size-8 place-items-center rounded-lg bg-gradient-to-br from-[#c4fa55] to-[#8fd400] text-xs font-bold text-brand-950">{{ initials }}</span>
              <span class="hidden text-left leading-tight xl:block">
                <span class="block text-[13px] font-semibold text-fg">{{ auth.user?.name }}</span>
                <span class="block text-[11px] capitalize text-muted">{{ area === 'Admin' ? 'Platform admin' : auth.role }}</span>
              </span>
            </button>
            <div v-if="userMenu" class="pop absolute right-0 top-full z-50 mt-2 w-60 p-1.5" role="menu">
              <div class="px-3 pb-2 pt-1.5">
                <p class="truncate text-sm font-semibold">{{ auth.user?.name }}</p>
                <p class="truncate text-xs text-muted">{{ auth.user?.email }}</p>
              </div>
              <div class="mb-1 border-t border-line" />
              <NuxtLink to="/app/settings" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm hover:bg-surface-2" role="menuitem"><UserRound class="size-4 text-faint" />My account</NuxtLink>
              <NuxtLink to="/app/settings#two-factor" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm hover:bg-surface-2" role="menuitem"><KeyRound class="size-4 text-faint" />Password & security</NuxtLink>
              <NuxtLink v-if="auth.user?.is_admin && area !== 'Admin'" to="/admin" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm hover:bg-surface-2" role="menuitem"><ShieldCheck class="size-4 text-faint" />Admin console</NuxtLink>
              <NuxtLink v-if="area === 'Admin'" to="/app" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm hover:bg-surface-2" role="menuitem"><LayoutDashboard class="size-4 text-faint" />Customer dashboard</NuxtLink>
              <div class="flex items-center justify-between gap-2 px-3 py-1.5">
                <span class="text-sm text-muted">Theme</span>
                <UiThemeSwitch />
              </div>
              <div class="my-1 border-t border-line" />
              <button class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm text-bad hover:bg-bad/10" role="menuitem" @click="auth.logout()"><LogOut class="size-4" />Sign out</button>
            </div>
          </div>
        </div>
      </header>

      <main class="mx-auto w-full flex-1 px-4 py-6 sm:px-6 lg:px-8" :class="wide ? 'max-w-[1600px]' : 'max-w-[1280px]'">
        <slot name="banners" />
        <slot />
      </main>
    </div>

    <AppCommandPalette v-model="search" :items="paletteItems" />
  </div>
</template>

<style scoped>
.sidebar { background: linear-gradient(to bottom, var(--color-brand-800), var(--color-brand-800) 40%, var(--color-brand-900)); }
/* Written plainly: Vue scopes the last part (.sidebar). :global(html.theme-dark) .sidebar
   compiled to html.theme-dark { … } and painted the whole page. */
html.theme-dark .sidebar { background: linear-gradient(to bottom, var(--color-brand-900), #101b38 50%, var(--color-brand-950)); }
</style>
