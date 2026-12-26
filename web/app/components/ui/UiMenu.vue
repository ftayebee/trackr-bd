<script setup lang="ts">
import type { Component } from 'vue'
import { NuxtLink } from '#components'
import { MoreHorizontal } from 'lucide-vue-next'

/**
 * A ⋯ button with a menu, by the WAI-ARIA menu button pattern: Enter, Space or an arrow opens it on an item, the arrows,
 * Home and End move, Escape closes it back to the button, Tab closes it and moves on. An item is a link (`to`) or a
 * command (`select`). One with `disabled` stays reachable, so its reason is read out, but does nothing.
 * It is drawn above the page, because a table's rounded corners would clip it, and kept inside the window.
 */
export interface MenuItem { key: string, label: string, icon?: Component, to?: string, disabled?: string | null }

const props = defineProps<{ label: string, items: MenuItem[], disabled?: boolean }>()
const emit = defineEmits<{ select: [key: string] }>()

const GAP = 8
const id = useId()
const open = ref(false)
const pos = ref({ top: 0, left: 0 })
const trigger = ref<HTMLButtonElement>()
const menu = ref<HTMLElement>()

const itemEls = () => [...(menu.value?.querySelectorAll<HTMLElement>('[role=menuitem]') ?? [])]
const focusItem = (i: number) => itemEls().at(i)?.focus({ preventScroll: true })

function place() {
  if (!open.value || !trigger.value || !menu.value) return
  const t = trigger.value.getBoundingClientRect()
  const { offsetWidth: w, offsetHeight: h } = menu.value
  const left = Math.max(GAP, Math.min(t.right - w, document.documentElement.clientWidth - w - GAP))
  const fitsBelow = t.bottom + 4 + h <= window.innerHeight - GAP
  pos.value = { left, top: fitsBelow ? t.bottom + 4 : Math.max(GAP, t.top - 4 - h) }
}
async function show(item: number) {
  if (props.disabled) return
  open.value = true
  await nextTick()
  place()
  await nextTick()
  focusItem(item)
}
function close(refocus = true) {
  if (!open.value) return
  if (refocus) trigger.value?.focus({ preventScroll: true })
  open.value = false
}

function onTriggerKey(e: KeyboardEvent) {
  if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return
  e.preventDefault()
  show(e.key === 'ArrowDown' ? 0 : -1)
}
function onMenuKey(e: KeyboardEvent) {
  const els = itemEls()
  const i = els.indexOf(document.activeElement as HTMLElement)
  // The browser moves on from the button, as if the menu had never been there.
  if (e.key === 'Tab') return close()
  const act: Record<string, () => void> = {
    'ArrowDown': () => focusItem((i + 1) % els.length),
    'ArrowUp': () => focusItem(i <= 0 ? -1 : i - 1),
    'Home': () => focusItem(0),
    'End': () => focusItem(-1),
    'Escape': () => close(),
    ' ': () => els[i]?.click(),
  }
  if (!act[e.key]) return
  e.preventDefault()
  e.stopPropagation()
  act[e.key]!()
}
function choose(item: MenuItem) {
  if (item.disabled) return
  close()
  if (!item.to) emit('select', item.key)
}

function onPointerDown(e: PointerEvent) {
  const target = e.target as Node
  if (!menu.value?.contains(target) && !trigger.value?.contains(target)) close(false)
}
watch(open, (on) => {
  const change = on ? 'addEventListener' : 'removeEventListener'
  document[change]('pointerdown', onPointerDown as EventListener)
  window[change]('scroll', place, true)
  window[change]('resize', place)
})
// An item that went away while it had the focus leaves the keyboard nowhere: close back to the button.
watch(() => props.items, () => { if (open.value && !menu.value?.contains(document.activeElement)) close() }, { flush: 'post' })
watch(() => props.disabled, (off) => { if (off) close() })
onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', onPointerDown as EventListener)
  window.removeEventListener('scroll', place, true)
  window.removeEventListener('resize', place)
})
</script>

<template>
  <button
    ref="trigger" type="button" class="grid size-10 shrink-0 place-items-center rounded-xl text-muted transition-colors hover:bg-surface-2 hover:text-fg aria-disabled:cursor-not-allowed aria-disabled:opacity-50"
    :aria-label="label" aria-haspopup="menu" :aria-expanded="open" :aria-controls="open ? id : undefined" :aria-disabled="disabled || undefined"
    @click="open ? close() : show(0)" @keydown="onTriggerKey"
  >
    <MoreHorizontal class="size-[18px]" aria-hidden="true" />
  </button>
  <Teleport to="body">
    <div
      v-if="open" :id="id" ref="menu" role="menu" :aria-label="label" class="pop fixed z-50 w-60 max-w-[calc(100vw-16px)] p-1.5 text-left"
      :style="{ top: `${pos.top}px`, left: `${pos.left}px` }" @keydown="onMenuKey"
    >
      <component
        :is="item.to ? NuxtLink : 'button'" v-for="item in items" :key="item.key"
        :to="item.to" :type="item.to ? undefined : 'button'" role="menuitem" tabindex="-1"
        :aria-labelledby="`${id}-${item.key}`" :aria-disabled="item.disabled ? true : undefined" :aria-describedby="item.disabled ? `${id}-${item.key}-why` : undefined"
        class="flex min-h-10 w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-sm aria-disabled:cursor-not-allowed"
        :class="item.disabled ? 'text-muted' : 'text-fg hover:bg-surface-2'" @click="choose(item)"
      >
        <component :is="item.icon" v-if="item.icon" class="size-4 shrink-0 text-faint" aria-hidden="true" />
        <span class="min-w-0">
          <span :id="`${id}-${item.key}`" class="block">{{ item.label }}</span>
          <span v-if="item.disabled" :id="`${id}-${item.key}-why`" class="block text-xs text-muted">{{ item.disabled }}</span>
        </span>
      </component>
    </div>
  </Teleport>
</template>
