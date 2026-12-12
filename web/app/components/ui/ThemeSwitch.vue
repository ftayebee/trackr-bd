<script setup lang="ts">
import type { ThemeChoice } from '~/composables/useTheme'

withDefaults(defineProps<{ size?: 'sm' | 'md' }>(), { size: 'sm' })
const theme = useTheme()
const options: { value: ThemeChoice, label: string, icon: string }[] = [
  { value: 'system', label: 'System', icon: 'M3 5h18v11H3zM8 20h8M12 16v4' },
  { value: 'light', label: 'Light', icon: 'M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10ZM12 1v2M12 21v2M4.2 4.2l1.4 1.4M18.4 18.4l1.4 1.4M1 12h2M21 12h2M4.2 19.8l1.4-1.4M18.4 5.6l1.4-1.4' },
  { value: 'dark', label: 'Dark', icon: 'M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z' },
]
</script>

<template>
  <div class="inline-flex items-center gap-0.5 rounded-xl border border-line bg-surface-2 p-0.5" role="radiogroup" aria-label="Theme">
    <button
      v-for="o in options" :key="o.value" type="button" role="radio"
      class="inline-flex items-center gap-1.5 transition"
      :class="[
        size === 'md' ? 'rounded-lg px-3 py-1.5 text-sm font-medium' : 'rounded-md p-1.5',
        theme.choice.value === o.value ? 'bg-surface text-signal shadow-sm ring-1 ring-line' : 'text-faint hover:text-fg',
      ]"
      :aria-checked="theme.choice.value === o.value" :title="o.label" :aria-label="size === 'sm' ? o.label : undefined"
      @click="theme.set(o.value)"
    >
      <svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path :d="o.icon" /></svg>
      <span v-if="size === 'md'">{{ o.label }}</span>
    </button>
  </div>
</template>
