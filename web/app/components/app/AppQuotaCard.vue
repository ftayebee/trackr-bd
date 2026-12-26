<script setup lang="ts">
import type { Usage } from '~/utils/types'
import { fmtCount, projectMonthEnd, shortDay } from '~/utils/usage-charts'

/** The account's monthly request pool, as a ring: how much is used, when it resets and where it is heading. */
const props = defineProps<{ usage: Usage }>()

const tone = computed(() => {
  if (['grace', 'blocked'].includes(props.usage.state)) return 'bad'
  if (['warn_80', 'warn_100'].includes(props.usage.state)) return 'warn'
  return 'ok'
})
const percentText = computed(() => props.usage.requests > 0 && props.usage.percent < 1 ? '<1%' : `${props.usage.percent}%`)

const RADIUS = 52
const LENGTH = 2 * Math.PI * RADIUS
// A sliver shows as soon as anything is used; past the limit the ring stays full.
const filled = computed(() => LENGTH * Math.min(100, Math.max(props.usage.percent, props.usage.requests > 0 ? 1 : 0)) / 100)

const resets = computed(() => props.usage.window_ends_at ? shortDay(props.usage.window_ends_at) : null)
const projection = computed(() => {
  const { requests, limit, state, window_started_at: start, window_ends_at: end } = props.usage
  // Refused requests are not counted, so a blocked account has no pace to project.
  if (!start || !end || state === 'blocked') return null
  const n = projectMonthEnd(requests, new Date(start), new Date(end), new Date())
  // An estimate, so three figures at most: 48,731 reads as 48.7k.
  return n === null ? null : { text: fmtNumber(Number(n.toPrecision(3))), over: n > limit }
})
const notice = computed(() => {
  switch (props.usage.state) {
    case 'blocked': return `Requests are refused: the monthly limit is used up. Upgrade to resume now${resets.value ? `, or wait for ${resets.value}` : ''}.`
    case 'grace': return `Over the plan's limit. Tracking stops ${props.usage.grace_ends_at ? fmtDate(props.usage.grace_ends_at) : 'soon'} unless you upgrade.`
    case 'warn_100': return 'The monthly limit is reached; a little headroom remains before tracking pauses.'
    case 'warn_80': return 'Getting close to the monthly limit.'
    default: return null
  }
})
</script>

<template>
  <section class="card flex min-w-0 flex-col p-5" aria-labelledby="quota-h" data-testid="quota-card">
    <h3 id="quota-h" class="text-sm font-semibold">Monthly quota</h3>
    <p class="mt-0.5 text-xs text-muted">Shared by all containers</p>

    <div
      class="relative mx-auto my-5 size-36" role="meter" aria-label="Monthly requests used" aria-valuemin="0" aria-valuemax="100"
      :aria-valuenow="Math.min(100, usage.percent)" :aria-valuetext="`${percentText} of the monthly limit`"
    >
      <svg viewBox="0 0 120 120" class="size-full -rotate-90" aria-hidden="true" fill="none" stroke-width="10">
        <circle cx="60" cy="60" :r="RADIUS" class="stroke-surface-2" />
        <circle
          v-if="filled" cx="60" cy="60" :r="RADIUS" :stroke-dasharray="`${filled} ${LENGTH}`"
          :class="{ 'stroke-signal': tone === 'ok', 'stroke-warn': tone === 'warn', 'stroke-bad': tone === 'bad' }"
        />
      </svg>
      <div class="absolute inset-0 grid place-content-center text-center" aria-hidden="true">
        <span class="font-display text-[26px] font-extrabold leading-tight tracking-tight">{{ percentText }}</span>
        <span class="text-xs text-muted">used</span>
      </div>
    </div>

    <dl class="mt-auto space-y-2 text-sm">
      <div class="flex justify-between gap-3"><dt class="text-muted">Requests</dt><dd class="text-right"><span class="font-medium">{{ fmtCount(usage.requests) }}</span> <span class="text-muted">of {{ fmtNumber(usage.limit) }}</span></dd></div>
      <div v-if="resets" class="flex justify-between gap-3"><dt class="text-muted">Resets</dt><dd class="font-medium">{{ resets }}</dd></div>
      <div v-if="projection" class="flex justify-between gap-3">
        <dt class="text-muted">Projected by reset</dt>
        <dd class="text-right font-medium" :class="{ 'text-warn': projection.over }">about {{ projection.text }}<span v-if="projection.over" class="block text-xs font-normal">over your limit</span></dd>
      </div>
    </dl>
    <p v-if="notice" class="mt-3 text-xs" :class="tone === 'bad' ? 'text-bad' : 'text-warn'">{{ notice }}</p>
  </section>
</template>
