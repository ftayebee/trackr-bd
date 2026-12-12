<script setup lang="ts">
import type { Usage } from '~/utils/types'

const props = defineProps<{ usage: Usage, compact?: boolean }>()

const tone = computed(() => {
  if (['grace', 'blocked'].includes(props.usage.state)) return 'bad'
  if (['warn_80', 'warn_100'].includes(props.usage.state)) return 'warn'
  return 'ok'
})
const width = computed(() => `${Math.min(100, Math.max(props.usage.percent, props.usage.requests > 0 ? 1 : 0))}%`)
const resets = computed(() => props.usage.window_ends_at
  ? new Date(props.usage.window_ends_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' })
  : null)
</script>

<template>
  <div>
    <div class="flex items-baseline justify-between gap-2 text-xs">
      <span><span class="font-medium text-fg">{{ fmtNumber(usage.requests) }}</span> <span class="text-muted">of {{ fmtNumber(usage.limit) }} requests</span></span>
      <span v-if="resets" class="text-faint">resets {{ resets }}</span>
    </div>
    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-surface-2" role="meter" :aria-valuenow="usage.percent" aria-valuemin="0" aria-valuemax="100" :aria-label="`${usage.percent}% of monthly requests used`">
      <div class="h-full rounded-full transition-all" :class="{ 'bg-signal': tone === 'ok', 'bg-warn': tone === 'warn', 'bg-bad': tone === 'bad' }" :style="{ width }" />
    </div>
    <template v-if="!compact">
      <p v-if="usage.state === 'grace'" class="mt-2 text-xs text-bad">
        Over the plan's limit ({{ usage.percent }}%). Tracking stops {{ usage.grace_ends_at ? fmtDate(usage.grace_ends_at) : 'soon' }} unless you upgrade.
      </p>
      <p v-else-if="usage.state === 'blocked'" class="mt-2 text-xs text-bad">
        Requests are refused: the monthly limit is used up. Upgrade to resume now{{ resets ? `, or wait for ${resets}` : '' }}.
      </p>
      <p v-else-if="usage.state === 'warn_100'" class="mt-2 text-xs text-warn">The monthly limit is reached; a little headroom remains before tracking pauses.</p>
    </template>
  </div>
</template>
