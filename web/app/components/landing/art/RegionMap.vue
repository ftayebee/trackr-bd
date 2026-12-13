<script setup lang="ts">
import { REGIONS, regionLabel, regionName } from '~/data/landing/regions'

/**
 * Informative: an abstract dotted world map with a glowing node per hosting region.
 * The land is a coarse, hand-drawn mask (5° rows, edges snapped to 2.5°), filled with a dot pattern,
 * so the whole map is one clip path and one rect rather than hundreds of elements.
 */

// Approximate city coordinates for each region in REGIONS (keyed by code). Global has no single place:
// it is drawn as a legend line under the map instead of a node.
const COORDS: Partial<Record<(typeof REGIONS)[number]['code'], { lat: number, lon: number, anchor: 'start' | 'end' }>> = {
  eu: { lat: 50.5, lon: 12.4, anchor: 'start' },
  usw: { lat: 45.5, lon: -122.9, anchor: 'end' },
  use: { lat: 39.0, lon: -77.5, anchor: 'start' },
}

const { t } = useI18n()
const TOP = 75 // latitude of the top edge
const W = 720
const H = 260
const x = (lon: number) => (lon + 180) * 2
const y = (lat: number) => (TOP - lat) * 2
const snap = (v: number) => Math.round(v / 5) * 5

// Land, one list of [west, east] longitude spans per 5° band from 75°N down to 55°S.
const LAND: [number, number][][] = [
  [[-125, -80], [-55, -22], [68, 135]],
  [[-165, -60], [-52, -25], [14, 180]],
  [[-165, -95], [-80, -65], [-50, -40], [-24, -14], [5, 180]],
  [[-160, -150], [-135, -95], [-80, -60], [-6, -2], [8, 16], [22, 140], [155, 162]],
  [[-130, -58], [-10, 1], [4, 142], [156, 160]],
  [[-125, -53], [-5, 135], [140, 145]],
  [[-125, -70], [-9, 3], [8, 28], [41, 47], [53, 132], [140, 145]],
  [[-123, -76], [-9, -1], [-1, 16], [21, 48], [54, 120], [126, 129], [132, 141]],
  [[-118, -80], [-10, 33], [35, 122], [130, 135]],
  [[-115, -97], [-82, -80], [-15, 33], [36, 50], [56, 121]],
  [[-106, -97], [-84, -75], [-17, 37], [39, 59], [68, 88], [92, 117]],
  [[-103, -88], [-17, 40], [42, 55], [73, 84], [95, 108], [120, 123]],
  [[-92, -83], [-74, -62], [-17, 51], [75, 80], [98, 109], [122, 126]],
  [[-78, -58], [-13, 49], [80, 82], [98, 105], [122, 126]],
  [[-80, -50], [9, 42], [98, 104], [109, 118]],
  [[-80, -44], [9, 41], [100, 106], [110, 117], [120, 122], [133, 150]],
  [[-80, -35], [12, 40], [106, 115], [138, 148]],
  [[-77, -38], [13, 41], [48, 50], [130, 137], [142, 144]],
  [[-71, -39], [12, 38], [44, 50], [122, 146]],
  [[-70, -41], [14, 36], [44, 48], [114, 151]],
  [[-71, -48], [15, 33], [113, 154]],
  [[-72, -52], [18, 29], [115, 138], [140, 152]],
  [[-73, -57], [140, 150], [174, 178]],
  [[-74, -63], [145, 148], [170, 175]],
  [[-75, -66], [167, 170]],
  [[-74, -68]],
]

const landPath = LAND.flatMap((spans, row) =>
  spans.map(([w, e]) => {
    const x0 = snap(x(w))
    const x1 = Math.max(snap(x(e)), x0 + 5)
    return `M${x0} ${row * 10}H${x1}V${row * 10 + 10}H${x0}Z`
  }),
).join('')

const nodes = REGIONS.flatMap((r) => {
  const c = COORDS[r.code]
  return c ? [{ code: r.code, name: regionName(t, r.code), x: x(c.lon), y: y(c.lat), anchor: c.anchor }] : []
})
const globalName = regionName(t, 'global')
const byCode = Object.fromEntries(nodes.map(n => [n.code, n]))
const arc = (a: { x: number, y: number }, b: { x: number, y: number }, lift: number) =>
  `M${a.x} ${a.y}Q${(a.x + b.x) / 2} ${Math.min(a.y, b.y) - lift} ${b.x} ${b.y}`
const links = [arc(byCode.usw!, byCode.use!, 26), arc(byCode.use!, byCode.eu!, 46)]

const label = t('security.mapLabel', { regions: REGIONS.map(r => regionLabel(t, r)).join(', ') })
</script>

<template>
  <svg :viewBox="`0 0 ${W} ${H}`" class="block h-auto w-full" role="img" :aria-label="label" data-testid="region-map" fill="none">
    <defs>
      <pattern id="art-map-dots" width="5" height="5" patternUnits="userSpaceOnUse">
        <circle cx="2.5" cy="2.5" r="1.2" class="fill-faint/80" />
      </pattern>
      <clipPath id="art-map-land">
        <path :d="landPath" />
      </clipPath>
      <radialGradient id="art-map-halo">
        <stop offset="0" style="stop-color: var(--color-accent)" stop-opacity="0.5" />
        <stop offset="0.35" style="stop-color: var(--color-accent)" stop-opacity="0.16" />
        <stop offset="1" style="stop-color: var(--color-accent)" stop-opacity="0" />
      </radialGradient>
    </defs>

    <rect :width="W" :height="H" fill="url(#art-map-dots)" clip-path="url(#art-map-land)" />

    <path v-for="d in links" :key="d" :d="d" class="stroke-server/60" stroke-width="1.4" stroke-dasharray="2 5" stroke-linecap="round" />

    <g v-for="n in nodes" :key="n.code">
      <circle :cx="n.x" :cy="n.y" r="34" fill="url(#art-map-halo)" />
      <circle :cx="n.x" :cy="n.y" r="8" class="fill-ink stroke-signal" stroke-width="1.5" />
      <circle :cx="n.x" :cy="n.y" r="3.5" class="fill-signal" />
      <text
        :x="n.anchor === 'start' ? n.x + 15 : n.x - 15"
        :y="n.y + 4.5"
        :text-anchor="n.anchor"
        font-size="13"
        font-weight="500"
        class="fill-fg stroke-ink font-sans"
        paint-order="stroke"
        stroke-width="5"
        stroke-linejoin="round"
      >{{ n.name }}</text>
    </g>

    <g data-testid="region-map-global">
      <circle cx="16" :cy="H - 14" r="5" class="fill-ink stroke-signal" stroke-width="1.5" />
      <circle cx="16" :cy="H - 14" r="2" class="fill-signal" />
      <text x="28" :y="H - 9.5" font-size="13" font-weight="500" class="fill-fg font-sans" paint-order="stroke" stroke="#07090d" stroke-width="5" stroke-linejoin="round">{{ globalName }}</text>
    </g>
  </svg>
</template>
