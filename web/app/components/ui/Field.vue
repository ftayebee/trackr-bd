<script setup lang="ts">
defineProps<{ label: string, error?: string[] | string, hint?: string, id: string }>()
</script>

<template>
  <div>
    <label :for="id" class="label">{{ label }}</label>
    <slot />
    <p v-if="error" class="mt-1.5 text-xs text-bad">{{ Array.isArray(error) ? error[0] : error }}</p>
    <p v-else-if="hint" class="mt-1.5 text-xs text-faint">{{ hint }}</p>
  </div>
</template>
