<script setup lang="ts">
import { MoreHorizontal } from 'lucide-vue-next'

/**
 * A table row's ⋯ menu. It is drawn above the page, because a table's scroll box would clip it.
 * One is open at a time. It closes on a click elsewhere, a scroll or a resize, and when an item calls `close`.
 * Items go in the default slot, which gets `close`.
 */
defineProps<{ label: string }>()
const pos = ref<{ top: number, right: number } | null>(null)
const close = () => { pos.value = null }

function toggle(e: MouseEvent) {
  if (pos.value) return close()
  window.dispatchEvent(new Event('admin-row-menu')) // closes any other open menu
  const r = (e.currentTarget as HTMLElement).getBoundingClientRect()
  pos.value = { top: r.bottom + 4, right: window.innerWidth - r.right }
}

onMounted(() => {
  window.addEventListener('admin-row-menu', close)
  document.addEventListener('click', close)
  window.addEventListener('scroll', close, true)
  window.addEventListener('resize', close)
})
onBeforeUnmount(() => {
  window.removeEventListener('admin-row-menu', close)
  document.removeEventListener('click', close)
  window.removeEventListener('scroll', close, true)
  window.removeEventListener('resize', close)
})
</script>

<template>
  <button class="rounded-lg p-1.5 text-muted hover:bg-surface-2 hover:text-fg" :aria-expanded="!!pos" aria-haspopup="menu" :aria-label="label" @click.stop="toggle">
    <MoreHorizontal class="size-4" />
  </button>
  <Teleport to="body">
    <div v-if="pos" class="pop fixed z-50 w-56 p-1.5 text-left" :style="{ top: `${pos.top}px`, right: `${pos.right}px` }" role="menu" @click.stop>
      <slot :close="close" />
    </div>
  </Teleport>
</template>

