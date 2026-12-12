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
      <div v-if="open" class="backdrop fixed inset-0 z-[90] flex items-end justify-center backdrop-blur-[3px] sm:items-center sm:p-6" @mousedown.self="open = false">
        <div class="panel pop w-full overflow-hidden rounded-b-none sm:rounded-3xl" :class="wide ? 'max-w-2xl' : 'max-w-md'" role="dialog" aria-modal="true" :aria-label="title">
          <div class="flex items-start justify-between gap-4 border-b border-line px-6 pb-4 pt-5">
            <h2 class="font-display text-lg font-bold">{{ title }}</h2>
            <button class="-mr-2 rounded-lg p-2 text-faint transition hover:bg-surface-2 hover:text-fg" aria-label="Close" @click="open = false">
              <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18" /></svg>
            </button>
          </div>
          <div class="max-h-[calc(92vh-6rem)] overflow-y-auto px-6 py-5">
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
.modal-enter-active .panel { transition: transform .25s cubic-bezier(.2,.8,.2,1); }
.modal-enter-from .panel { transform: translateY(12px) scale(.98); }
</style>
