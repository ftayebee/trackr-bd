<script setup lang="ts">
import { Menu, X } from 'lucide-vue-next'
import { NAV } from '~/data/landing/nav'

const { t } = useI18n()
const localePath = useLocalePath()
const route = useRoute()
const onPricing = computed(() => route.path === localePath('/pricing'))

/** Header background: transparent at the very top, frosted once the page moves under it. */
const scrolled = ref(false)

/** The open dropdown; one at a time. */
const openMenu = ref<string | null>(null)
function setMenu(id: string, open: boolean) {
  if (open) openMenu.value = id
  else if (openMenu.value === id) openMenu.value = null
}

/** The mobile menu: a modal sheet from the right, below lg. */
const sheetOpen = ref(false)
const sheet = ref<HTMLElement>()
const sheetButton = ref<HTMLButtonElement>()

function lockScroll(locked: boolean) {
  const gap = window.innerWidth - document.documentElement.clientWidth
  document.documentElement.style.overflow = locked ? 'hidden' : ''
  // Where the scrollbar takes up room, hold its place so the page does not shift.
  document.body.style.paddingRight = locked && gap > 0 ? `${gap}px` : ''
}
function onSheetKey(e: KeyboardEvent) {
  if (e.key === 'Escape') return closeSheet()
  if (e.key !== 'Tab' || !sheet.value) return
  const stops = [...sheet.value.querySelectorAll<HTMLElement>('a[href], button')]
  const first = stops[0]
  const last = stops.at(-1)
  const active = document.activeElement
  const inside = active !== sheet.value && sheet.value.contains(active)
  if (e.shiftKey ? !inside || active === first : !inside || active === last) {
    e.preventDefault()
    ;(e.shiftKey ? last : first)?.focus()
  }
}
async function openSheet() {
  sheetOpen.value = true
  lockScroll(true)
  document.addEventListener('keydown', onSheetKey)
  await nextTick()
  sheet.value?.focus()
}
/** Focus goes back to the menu button, except when a link was followed: then it belongs to the destination. */
function closeSheet(restoreFocus = true) {
  if (!sheetOpen.value) return
  sheetOpen.value = false
  lockScroll(false)
  document.removeEventListener('keydown', onSheetKey)
  if (restoreFocus) sheetButton.value?.focus({ preventScroll: true })
}

watch(() => route.fullPath, () => {
  openMenu.value = null
  closeSheet(false)
})

let cleanup: (() => void) | undefined
onMounted(() => {
  const onScroll = () => { scrolled.value = window.scrollY > 4 }
  onScroll()
  window.addEventListener('scroll', onScroll, { passive: true })
  // Turning a tablet or widening the window brings the full bar back; the sheet has no place there.
  const wide = window.matchMedia('(min-width: 64rem)')
  const onWide = () => { if (wide.matches) closeSheet(false) }
  wide.addEventListener('change', onWide)
  cleanup = () => {
    window.removeEventListener('scroll', onScroll)
    wide.removeEventListener('change', onWide)
  }
})
onBeforeUnmount(() => {
  cleanup?.()
  closeSheet(false)
})
</script>

<template>
  <header
    class="sticky top-0 z-40 border-b transition-[background-color,border-color,box-shadow] duration-300 motion-reduce:transition-none"
    :class="scrolled
      ? 'border-line/80 bg-ink-2/80 shadow-[0_1px_2px_rgb(11_21_48/0.04),0_8px_24px_-16px_rgb(11_21_48/0.25)] backdrop-blur-md supports-[backdrop-filter]:bg-ink-2/70'
      : 'border-transparent bg-ink'"
    :data-scrolled="scrolled ? 'true' : 'false'"
  >
    <!-- Three columns from lg: logo | menus | actions. The outer columns share the free space equally, so the menus sit
         on the page's centre line; where the actions need more than their share, the menus shift instead of overlapping. -->
    <div class="mx-auto grid h-16 max-w-6xl grid-cols-[minmax(0,1fr)_auto] items-center gap-2 px-4 min-[360px]:px-5 sm:gap-6 sm:px-8 lg:grid-cols-[minmax(max-content,1fr)_auto_minmax(max-content,1fr)]">
      <NuxtLink :to="localePath('/')" class="flex items-center justify-self-start rounded-md" :aria-label="t('header.home')">
        <!-- Narrow phones: the mark alone; the full logo from 480px. -->
        <AppBrandLogo part="icon" :height="34" eager class="min-[480px]:hidden" alt="Trackr BD" />
        <LandingLogo eager :height="28" class="hidden min-[480px]:block sm:hidden" />
        <LandingLogo eager :height="34" class="hidden sm:block" />
      </NuxtLink>

      <nav :aria-label="t('header.main')" class="hidden lg:block" data-testid="main-nav">
        <ul class="flex items-center gap-0.5">
          <li v-for="g in NAV" :key="g.id">
            <LandingNavMenu :group="g" :open="openMenu === g.id" @update:open="setMenu(g.id, $event)" @navigate="openMenu = null" />
          </li>
          <li>
            <NuxtLink
              :to="localePath('/pricing')"
              class="block rounded-full px-3.5 py-2 text-sm font-medium transition-colors duration-200 hover:text-fg motion-reduce:transition-none"
              :class="onPricing ? 'text-fg' : 'text-muted'"
              data-testid="pricing-link"
            >{{ t('header.nav.pricing') }}</NuxtLink>
          </li>
        </ul>
      </nav>

      <div class="flex items-center justify-self-end gap-1.5 sm:gap-2">
        <LandingLangSwitch />
        <!-- Phones: "Sign in" is in the menu. -->
        <NuxtLink to="/login" class="btn hidden px-3 text-muted hover:text-fg sm:inline-flex">{{ t('common.signIn') }}</NuxtLink>
        <!-- Below 360px the button tightens, so the longer Bangla one still fits beside the menu button. -->
        <NuxtLink to="/register" class="btn-primary px-2.5 py-2 text-[13px] min-[360px]:px-3.5 min-[360px]:text-sm">{{ t('common.startFree') }}</NuxtLink>
        <button
          ref="sheetButton"
          type="button"
          class="grid size-10 shrink-0 place-items-center rounded-lg text-fg transition-colors hover:bg-surface-2 motion-reduce:transition-none lg:hidden"
          :aria-label="t('header.openMenu')"
          aria-haspopup="dialog"
          :aria-expanded="sheetOpen"
          data-testid="menu-button"
          @click="openSheet"
        >
          <Menu :size="22" aria-hidden="true" />
        </button>
      </div>
    </div>

    <!-- In <body>, not in the header: the frosted header's backdrop-filter would contain a fixed element. -->
    <ClientOnly>
      <Teleport to="body">
        <Transition
          enter-active-class="transition-opacity duration-200 ease-out motion-reduce:transition-none"
          leave-active-class="transition-opacity duration-200 ease-in motion-reduce:transition-none"
          enter-from-class="is-away opacity-0"
          leave-to-class="is-away opacity-0"
        >
          <div v-if="sheetOpen" class="group/sheet fixed inset-0 z-50 overflow-hidden bg-fg/40" data-testid="nav-backdrop" @click.self="closeSheet()">
            <div
              ref="sheet"
              role="dialog"
              aria-modal="true"
              :aria-label="t('header.menuTitle')"
              tabindex="-1"
              class="absolute inset-y-0 right-0 flex w-full max-w-sm flex-col border-l border-line bg-surface shadow-[var(--shadow-frame)] outline-none transition-transform duration-200 ease-out group-[.is-away]/sheet:translate-x-8 motion-reduce:transition-none"
            >
              <div class="flex h-16 shrink-0 items-center justify-between border-b border-line px-5">
                <LandingLogo eager :height="28" />
                <button
                  type="button"
                  class="grid size-10 place-items-center rounded-lg text-fg transition-colors hover:bg-surface-2 motion-reduce:transition-none"
                  :aria-label="t('header.closeMenu')"
                  @click="closeSheet()"
                >
                  <X :size="22" aria-hidden="true" />
                </button>
              </div>

              <nav :aria-label="t('header.main')" class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain px-3 py-5">
                <LandingNavMenu v-for="g in NAV" :key="g.id" inline :group="g" @navigate="closeSheet(false)" />
                <div class="border-t border-line pt-3">
                  <NuxtLink :to="localePath('/pricing')" class="block rounded-lg px-2 py-2.5 text-sm font-semibold text-fg transition-colors hover:bg-surface-2 motion-reduce:transition-none" @click="closeSheet(false)">{{ t('header.nav.pricing') }}</NuxtLink>
                </div>
              </nav>

              <div class="shrink-0 space-y-4 border-t border-line p-5">
                <div class="flex items-center justify-between">
                  <span class="text-sm text-muted" aria-hidden="true">{{ t('lang.navLabel') }}</span>
                  <LandingLangSwitch />
                </div>
                <div class="grid grid-cols-2 gap-3">
                  <NuxtLink to="/login" class="btn-ghost" @click="closeSheet(false)">{{ t('common.signIn') }}</NuxtLink>
                  <NuxtLink to="/register" class="btn-primary" @click="closeSheet(false)">{{ t('common.startFree') }}</NuxtLink>
                </div>
              </div>
            </div>
          </div>
        </Transition>
      </Teleport>
    </ClientOnly>
  </header>
</template>
