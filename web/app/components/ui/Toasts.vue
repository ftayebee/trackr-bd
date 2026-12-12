<script setup lang="ts">
const { toasts } = useToast()
const tone = { ok: 'border-l-[3px] border-l-ok text-fg', bad: 'border-l-[3px] border-l-bad text-fg', info: 'text-fg' }
</script>

<template>
  <div class="pointer-events-none fixed bottom-4 right-4 z-[100] flex w-[min(380px,calc(100vw-2rem))] flex-col gap-2" aria-live="polite">
    <TransitionGroup name="toast">
      <div v-for="t in toasts" :key="t.id" class="pointer-events-auto pop px-4 py-3 text-sm" :class="tone[t.kind]">
        {{ t.text }}
      </div>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.toast-enter-active, .toast-leave-active { transition: all .22s ease; }
.toast-enter-from, .toast-leave-to { opacity: 0; transform: translateY(8px); }
</style>
