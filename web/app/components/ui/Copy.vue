<script setup lang="ts">
const props = defineProps<{ value: string, label?: string }>()
const copied = ref(false)
async function copy() {
  await navigator.clipboard.writeText(props.value)
  copied.value = true
  setTimeout(() => { copied.value = false }, 1400)
}
</script>

<template>
  <button type="button" class="inline-flex items-center gap-1 rounded-md px-1.5 py-1 text-xs text-muted transition hover:bg-surface-2 hover:text-fg" :aria-label="`Copy ${label ?? value}`" @click="copy">
    <svg v-if="!copied" viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="11" height="11" rx="2" /><path d="M5 15V6a2 2 0 0 1 2-2h9" /></svg>
    <svg v-else viewBox="0 0 24 24" class="h-3.5 w-3.5 text-ok" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m5 12 5 5L20 7" /></svg>
    <span v-if="label">{{ copied ? 'Copied' : label }}</span>
  </button>
</template>
