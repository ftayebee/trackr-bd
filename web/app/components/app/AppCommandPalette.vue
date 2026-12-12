<script setup lang="ts">
/** Ctrl K page search: type to filter, arrows to move, Enter to open. */
import type { Component } from 'vue'
import { CornerDownLeft, Search } from 'lucide-vue-next'

const open = defineModel<boolean>({ default: false })
const props = defineProps<{ items: { to: string, label: string, group: string, icon: Component }[] }>()

const query = ref('')
const index = ref(0)
const input = ref<HTMLInputElement>()

const results = computed(() => {
  const q = query.value.trim().toLowerCase()
  return q ? props.items.filter(i => `${i.label} ${i.group}`.toLowerCase().includes(q)) : props.items
})
watch(results, () => { index.value = 0 })
watch(open, (o) => {
  if (!o) return
  query.value = ''
  index.value = 0
  nextTick(() => input.value?.focus())
})

function go(to?: string) {
  if (!to) return
  open.value = false
  navigateTo(to)
}
function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape') open.value = false
  else if (e.key === 'ArrowDown') { e.preventDefault(); index.value = Math.min(results.value.length - 1, index.value + 1) }
  else if (e.key === 'ArrowUp') { e.preventDefault(); index.value = Math.max(0, index.value - 1) }
  else if (e.key === 'Enter') { e.preventDefault(); go(results.value[index.value]?.to) }
}
</script>

<template>
  <Teleport to="body">
    <Transition name="palette">
      <div v-if="open" class="fixed inset-0 z-[95] flex items-start justify-center p-4 pt-[12vh]" role="dialog" aria-modal="true" aria-label="Search pages">
        <div class="backdrop absolute inset-0 backdrop-blur-[3px]" @click="open = false" />
        <div class="panel pop relative w-full max-w-xl overflow-hidden p-0">
          <div class="flex items-center gap-3 border-b border-line px-4">
            <Search class="size-5 shrink-0 text-faint" />
            <input ref="input" v-model="query" class="h-14 w-full bg-transparent text-[15px] text-fg placeholder:text-faint focus:outline-none" placeholder="Search pages…" @keydown="onKey">
            <kbd class="rounded-md border border-line-2 bg-surface-2 px-1.5 py-0.5 text-[11px] font-semibold text-muted">Esc</kbd>
          </div>
          <ul class="max-h-[50vh] overflow-y-auto p-1.5">
            <li v-for="(r, i) in results" :key="r.to">
              <button
                class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm transition-colors"
                :class="i === index ? 'bg-brand-500/10 text-fg' : 'text-muted'"
                @mouseenter="index = i" @click="go(r.to)"
              >
                <span class="grid size-8 shrink-0 place-items-center rounded-lg" :class="i === index ? 'bg-brand-500/15 text-signal' : 'bg-surface-2 text-faint'">
                  <component :is="r.icon" class="size-4" />
                </span>
                <span class="min-w-0 flex-1">
                  <span class="block truncate font-medium text-fg">{{ r.label }}</span>
                  <span class="block truncate text-xs text-faint">{{ r.group }}</span>
                </span>
                <CornerDownLeft v-if="i === index" class="size-4 shrink-0 text-faint" />
              </button>
            </li>
            <li v-if="!results.length" class="px-3 py-8 text-center text-sm text-muted">No page matches “{{ query }}”.</li>
          </ul>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.palette-enter-active, .palette-leave-active { transition: opacity .18s ease; }
.palette-enter-active .panel, .palette-leave-active .panel { transition: transform .22s cubic-bezier(.2,.8,.2,1); }
.palette-enter-from, .palette-leave-to { opacity: 0; }
.palette-enter-from .panel { transform: translateY(-8px) scale(.98); }
</style>
