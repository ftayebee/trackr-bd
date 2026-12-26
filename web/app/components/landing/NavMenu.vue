<script setup lang="ts">
import { BookOpen, ChevronDown, CircleHelp, Columns3, Download, LayoutDashboard, Plug, Route, Scale, SearchCheck, Table2 } from 'lucide-vue-next'
import type { Component } from 'vue'
import { NuxtLink } from '#components'
import type { NavGroup, NavIcon, NavTarget } from '~/data/landing/nav'

/**
 * One group of header links. In the bar it is a button with a dropdown panel; `inline` (the mobile sheet) lists the
 * same links under a heading, always open. The panel holds plain links, so Tab walks through them.
 */
const props = defineProps<{ group: NavGroup, inline?: boolean }>()
const open = defineModel<boolean>('open', { default: false })
/** A link was followed. */
const emit = defineEmits<{ navigate: [] }>()

const { t } = useI18n()
const localePath = useLocalePath()
const route = useRoute()

const ICONS: Record<NavIcon, Component> = {
  route: Route,
  dashboard: LayoutDashboard,
  dns: SearchCheck,
  plug: Plug,
  scale: Scale,
  columns: Columns3,
  table: Table2,
  book: BookOpen,
  download: Download,
  help: CircleHelp,
}

// On the landing page the section links scroll; elsewhere (the docs) they go back to that section of the home page.
const onHome = computed(() => route.path === localePath('/'))
const sectionHref = (id: string) => (onHome.value ? `#${id}` : `${localePath('/')}#${id}`)
function pageHref(path: string) {
  const [page, hash] = path.split('#')
  return localePath(page!) + (hash ? `#${hash}` : '')
}
const linkProps = (to: NavTarget) => {
  if ('section' in to) return { href: sectionHref(to.section) }
  if ('href' in to) return { href: to.href, download: '' }
  return { to: pageHref(to.path) }
}

const root = ref<HTMLElement>()
const button = ref<HTMLButtonElement>()
const baseId = computed(() => `${props.inline ? 'nav-sheet' : 'nav-menu'}-${props.group.id}`)

// A mouse opens the menu by hovering; the delay lets the pointer cross to the panel. The click that follows a hover
// keeps the menu open instead of closing it at once, and it then stays until dismissed.
const CLOSE_DELAY_MS = 180
let pinned = false
let closeTimer: ReturnType<typeof setTimeout> | undefined

function onEnter(e: PointerEvent) {
  if (e.pointerType !== 'mouse') return
  clearTimeout(closeTimer)
  open.value = true
}
function onLeave(e: PointerEvent) {
  if (e.pointerType !== 'mouse' || pinned) return
  clearTimeout(closeTimer)
  closeTimer = setTimeout(() => { open.value = false }, CLOSE_DELAY_MS)
}
function onClick() {
  const close = open.value && pinned
  pinned = !close
  open.value = !close
}
function onFocusOut(e: FocusEvent) {
  const to = e.relatedTarget as Node | null
  if (to && !root.value?.contains(to)) open.value = false
}

function onKeydown(e: KeyboardEvent) {
  if (e.key !== 'Escape') return
  open.value = false
  // Back to the button, unless the visitor is typing somewhere else and only the pointer opened the menu.
  const active = document.activeElement
  if (!active || active === document.body || root.value?.contains(active)) button.value?.focus()
}
function onPointerDown(e: PointerEvent) {
  if (!root.value?.contains(e.target as Node)) open.value = false
}
function unlisten() {
  clearTimeout(closeTimer)
  document.removeEventListener('keydown', onKeydown)
  document.removeEventListener('pointerdown', onPointerDown)
}
watch(open, (isOpen) => {
  if (isOpen) {
    document.addEventListener('keydown', onKeydown)
    document.addEventListener('pointerdown', onPointerDown)
  }
  else {
    pinned = false
    unlisten()
  }
})
onBeforeUnmount(unlisten)
</script>

<template>
  <div ref="root" class="relative" v-on="inline ? {} : { pointerenter: onEnter, pointerleave: onLeave, focusout: onFocusOut }">
    <h2 v-if="inline" :id="`${baseId}-title`" class="px-2 text-[13px] font-semibold text-fg">{{ t(`header.menu.${group.id}.title`) }}</h2>
    <button
      v-else
      :id="`${baseId}-title`"
      ref="button"
      type="button"
      :aria-expanded="open"
      :aria-controls="baseId"
      class="flex items-center gap-1 rounded-full py-2 pl-3.5 pr-2.5 text-sm font-medium transition-colors duration-200 motion-reduce:transition-none"
      :class="open ? 'bg-accent/30 text-fg' : 'text-muted hover:text-fg'"
      @click="onClick"
    >
      {{ t(`header.menu.${group.id}.title`) }}
      <ChevronDown :size="15" aria-hidden="true" class="transition-transform duration-200 motion-reduce:transition-none" :class="{ 'rotate-180': open }" />
    </button>

    <Transition
      enter-active-class="transition duration-150 ease-out motion-reduce:transition-none"
      leave-active-class="pointer-events-none transition duration-100 ease-in motion-reduce:transition-none"
      enter-from-class="-translate-y-1 opacity-0"
      leave-to-class="-translate-y-1 opacity-0"
    >
      <!-- The top padding bridges the gap to the button, so the pointer never leaves the menu on its way down. -->
      <div v-show="inline || open" :id="baseId" :class="inline ? 'pt-1.5' : 'absolute -left-2 top-full z-10 w-80 pt-2.5'">
        <ul :aria-labelledby="`${baseId}-title`" :class="{ 'card p-2 shadow-[var(--shadow-frame)]': !inline }">
          <li v-for="item in group.items" :key="item.id">
            <component
              :is="'path' in item.to ? NuxtLink : 'a'"
              v-bind="linkProps(item.to)"
              class="group flex items-start gap-3 rounded-lg p-2 transition-colors hover:bg-surface-2 focus-visible:bg-surface-2 focus-visible:-outline-offset-2 motion-reduce:transition-none"
              @click="emit('navigate')"
            >
              <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-accent/20 text-signal transition-colors group-hover:bg-accent/40 motion-reduce:transition-none">
                <component :is="ICONS[item.icon]" :size="18" :stroke-width="1.8" aria-hidden="true" />
              </span>
              <span class="min-w-0">
                <span class="block text-sm font-medium text-fg">{{ t(`header.menu.${group.id}.items.${item.id}.label`) }}</span>
                <span class="mt-0.5 block text-xs leading-snug text-muted">{{ t(`header.menu.${group.id}.items.${item.id}.hint`) }}</span>
              </span>
            </component>
          </li>
        </ul>
      </div>
    </Transition>
  </div>
</template>
