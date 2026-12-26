<script setup lang="ts">
import { barGeometry, fmtCount, niceMax } from '~/utils/usage-charts'

const props = withDefaults(defineProps<{
  points: { label: string, value: number }[]
  tone?: 'signal' | 'server' | 'amber'
  height?: number
  ariaLabel: string
}>(), { tone: 'signal', height: 200 })

const fills = { signal: 'fill-signal', server: 'fill-server', amber: 'fill-warn' }

// Room around the plot: the scale's labels on the left, the days below.
const LEFT = 44
const TOP = 8
const BOTTOM = 24

// Drawn at the real pixel width, so text and bars keep their size on every screen.
const root = ref<HTMLElement | null>(null)
const width = ref(0)
let observer: ResizeObserver | undefined
onMounted(() => {
  if (!root.value) return
  width.value = root.value.clientWidth
  observer = new ResizeObserver(([entry]) => { width.value = entry!.contentRect.width })
  observer.observe(root.value)
})
onBeforeUnmount(() => observer?.disconnect())

const plotW = computed(() => Math.max(0, width.value - LEFT))
const plotH = computed(() => Math.max(0, props.height - TOP - BOTTOM))
const slot = computed(() => props.points.length ? plotW.value / props.points.length : 0)
const centre = (i: number) => LEFT + (i + 0.5) * slot.value

const max = computed(() => niceMax(Math.max(0, ...props.points.map(p => p.value))))
// Values are counts, so the scale never shows a half.
const ticks = computed(() => (max.value % 2 ? [0, max.value] : [0, max.value / 2, max.value])
  .map(value => ({ value, y: TOP + plotH.value * (1 - value / max.value) })))

/** Rounded at the top, square on the baseline. */
const bars = computed(() => barGeometry(props.points.map(p => p.value), plotW.value, plotH.value).map(({ x, y, w, h }) => {
  const r = Math.min(4, w / 2, h)
  const left = LEFT + x
  const top = TOP + y
  return h ? `M${left},${top + h}V${top + r}Q${left},${top} ${left + r},${top}H${left + w - r}Q${left + w},${top} ${left + w},${top + r}V${top + h}Z` : ''
}))

const dayLabels = computed(() => {
  const n = props.points.length
  if (slot.value >= 48) return props.points.map((p, i) => ({ text: p.label, x: centre(i), anchor: 'middle' }))
  if (n < 3) return props.points.slice(0, 1).map(p => ({ text: p.label, x: centre(0), anchor: 'middle' }))
  const mid = Math.floor((n - 1) / 2)
  return [
    { text: props.points[0]!.label, x: LEFT, anchor: 'start' },
    { text: props.points[mid]!.label, x: centre(mid), anchor: 'middle' },
    { text: props.points[n - 1]!.label, x: width.value, anchor: 'end' },
  ]
})

// The bar under the pointer, else the focused one. The chart is one tab stop; arrow keys move between its bars.
const hovered = ref<number | null>(null)
const focused = ref<number | null>(null)
const current = ref(0)
const hits = ref<HTMLElement[]>([])
const active = computed(() => {
  const i = hovered.value ?? focused.value
  return i !== null && i < props.points.length ? i : null
})
watch(() => props.points.length, (n) => {
  hovered.value = focused.value = null
  current.value = Math.max(0, n - 1)
}, { immediate: true })

function onKey(e: KeyboardEvent) {
  const last = props.points.length - 1
  const to = { ArrowLeft: Math.max(0, current.value - 1), ArrowRight: Math.min(last, current.value + 1), Home: 0, End: last }[e.key]
  if (to === undefined) return
  e.preventDefault()
  current.value = to
  hits.value[to]?.focus()
}

const tip = computed(() => {
  if (active.value === null) return null
  const i = active.value
  const y = TOP + plotH.value * (1 - props.points[i]!.value / max.value)
  return {
    ...props.points[i]!,
    // Kept inside the chart's edges; beside the top of the bar.
    left: `${Math.max(56, Math.min(width.value - 56, centre(i)))}px`,
    top: `${Math.max(44, y - 6)}px`,
  }
})
</script>

<template>
  <div ref="root" class="relative min-w-0" :style="{ height: `${height}px` }">
    <svg v-if="width" role="img" :aria-label="ariaLabel" :width="width" :height="height" class="absolute inset-0 block">
      <g v-for="t in ticks" :key="t.value">
        <line :x1="LEFT" :x2="width" :y1="t.y" :y2="t.y" class="stroke-line" shape-rendering="crispEdges" />
        <text :x="LEFT - 8" :y="t.y" dy="0.32em" text-anchor="end" class="fill-muted text-[11px] tabular-nums">{{ fmtNumber(t.value) }}</text>
      </g>
      <rect v-if="active !== null" :x="LEFT + active * slot" :y="TOP" :width="slot" :height="plotH" class="fill-surface-2" />
      <g :class="fills[tone]">
        <path v-for="(d, i) in bars" :key="i" :d="d" class="transition-opacity" :class="{ 'opacity-50': active !== null && active !== i }" />
      </g>
      <text v-for="(l, i) in dayLabels" :key="i" :x="l.x" :y="height - 6" :text-anchor="l.anchor" class="fill-muted text-[11px]">{{ l.text }}</text>
    </svg>

    <!-- The whole column is the target, not just the painted bar. -->
    <div v-if="width" class="absolute flex" role="group" :aria-label="`${ariaLabel}: use the arrow keys to read each bar`" :style="{ left: `${LEFT}px`, right: 0, top: `${TOP}px`, height: `${plotH}px` }" @keydown="onKey" @pointerleave="hovered = null">
      <button
        v-for="(p, i) in points" :key="i" ref="hits" type="button" class="h-full min-w-0 flex-1 cursor-default"
        :tabindex="i === current ? 0 : -1" :aria-label="`${p.label}: ${fmtCount(p.value)}`"
        @pointerenter="hovered = i" @focus="focused = current = i" @blur="focused = null"
      />
    </div>

    <div v-if="tip" aria-hidden="true" class="pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-full whitespace-nowrap rounded-lg border border-line-2 bg-surface px-2.5 py-1 text-center text-xs" :style="{ left: tip.left, top: tip.top }">
      <span class="block font-semibold tabular-nums text-fg">{{ fmtCount(tip.value) }}</span>
      <span class="block text-muted">{{ tip.label }}</span>
    </div>

    <div class="sr-only">
      <table>
        <caption>{{ ariaLabel }}</caption>
        <thead><tr><th scope="col">Day</th><th scope="col">Count</th></tr></thead>
        <tbody>
          <tr v-for="(p, i) in points" :key="i"><th scope="row">{{ p.label }}</th><td>{{ fmtCount(p.value) }}</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
