<script setup lang="ts">
import { USAGE_RANGES, type UsageRange } from '~/composables/useWorkspaceUsage'

/** The 7, 30 or 90 day choice above the usage charts. */
const days = defineModel<UsageRange>({ required: true })
</script>

<template>
  <div class="inline-flex rounded-full bg-surface-2 p-1 text-sm ring-1 ring-line" role="group" aria-label="Range">
    <button
      v-for="r in USAGE_RANGES" :key="r" type="button" class="rounded-full px-3.5 py-1 transition-colors"
      :class="days === r ? 'bg-signal text-ink' : 'text-muted hover:text-fg'" :aria-pressed="days === r" @click="days = r"
    >{{ r }} days</button>
  </div>
</template>
