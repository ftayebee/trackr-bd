<script setup lang="ts">
import { CircleAlert, CircleCheck, Info } from 'lucide-vue-next'

const { toasts } = useToast()
const icons = { ok: CircleCheck, bad: CircleAlert, info: Info }
const colors = { ok: 'text-ok', bad: 'text-bad', info: 'text-server' }
</script>

<template>
  <div class="pointer-events-none fixed bottom-4 right-4 z-[100] flex w-[min(380px,calc(100vw-2rem))] flex-col gap-2" aria-live="polite">
    <TransitionGroup name="toast">
      <div v-for="t in toasts" :key="t.id" class="pop pointer-events-auto flex items-start gap-3 p-4 backdrop-blur-xl">
        <component :is="icons[t.kind]" class="mt-px size-5 shrink-0" :class="colors[t.kind]" />
        <p class="min-w-0 flex-1 text-sm font-medium text-fg">{{ t.text }}</p>
      </div>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.toast-enter-active, .toast-leave-active { transition: all .25s cubic-bezier(.2,.8,.2,1); }
.toast-enter-from, .toast-leave-to { opacity: 0; transform: translateY(10px) scale(.97); }
</style>
