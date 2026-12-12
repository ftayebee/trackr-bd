<script setup lang="ts">
defineProps<{ url: string }>()
</script>

<template>
  <figure class="overflow-hidden rounded-xl border border-line-2 bg-surface shadow-[var(--shadow-frame)]">
    <div class="flex items-center gap-3 border-b border-line bg-surface-2 px-4 py-2.5">
      <span class="flex gap-1.5" aria-hidden="true">
        <span class="h-2.5 w-2.5 rounded-full bg-line-2" />
        <span class="h-2.5 w-2.5 rounded-full bg-line-2" />
        <span class="h-2.5 w-2.5 rounded-full bg-line-2" />
      </span>
      <span class="mono min-w-0 flex-1 truncate rounded-md bg-ink px-3 py-1 text-xs text-muted">{{ url }}</span>
    </div>
    <slot />
  </figure>
</template>
