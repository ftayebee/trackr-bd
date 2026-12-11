<script setup lang="ts">
const open = defineModel<boolean>({ default: false })
defineProps<{ title: string, wide?: boolean }>()

function onKey(e: KeyboardEvent) { if (e.key === 'Escape') open.value = false }
onMounted(() => document.addEventListener('keydown', onKey))
onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
</script>

<template>
  <Teleport to="body">
    <Transition name="modal">
      <div v-if="open" class="fixed inset-0 z-[90] grid place-items-center bg-black/70 p-4 backdrop-blur-sm" @mousedown.self="open = false">
        <div class="card w-full shadow-2xl shadow-black/60" :class="wide ? 'max-w-2xl' : 'max-w-md'" role="dialog" aria-modal="true" :aria-label="title">
          <div class="flex items-center justify-between border-b border-line px-5 py-4">
            <h2 class="font-display text-lg font-semibold">{{ title }}</h2>
            <button class="rounded-md p-1 text-muted hover:bg-surface-2 hover:text-fg" aria-label="Close" @click="open = false">
              <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18" /></svg>
            </button>
          </div>
          <div class="p-5">
            <slot />
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.modal-enter-active, .modal-leave-active { transition: opacity .18s ease; }
.modal-enter-from, .modal-leave-to { opacity: 0; }
</style>
