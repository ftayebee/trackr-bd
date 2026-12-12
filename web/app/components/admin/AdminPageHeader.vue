<script setup lang="ts">
defineProps<{ title: string, eyebrow?: string, subtitle?: string }>()
</script>

<template>
  <div class="flex flex-wrap items-end justify-between gap-4">
    <div class="min-w-0">
      <p class="label">{{ eyebrow ?? 'Admin' }}</p>
      <h1 class="font-display text-3xl font-semibold tracking-tight">{{ title }}</h1>
      <p v-if="subtitle" class="mt-1 text-sm text-muted">{{ subtitle }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <slot name="actions" />
    </div>
  </div>
</template>
