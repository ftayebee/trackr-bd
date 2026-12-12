<script setup lang="ts">
// Decorative: a cookie inside a 7-segment expiry ring, one segment per day; day 8 is crossed out.
import { ITP_SCRIPT_COOKIE_DAYS } from '~/data/landing/sources'

const { t } = useI18n()
const C = { x: 70, y: 60 }
const R = 40
const GAP = 7 // degrees between day segments

function point(deg: number) {
  const a = (deg * Math.PI) / 180
  return `${(C.x + R * Math.cos(a)).toFixed(2)} ${(C.y + R * Math.sin(a)).toFixed(2)}`
}

const days = Array.from({ length: ITP_SCRIPT_COOKIE_DAYS }, (_, i) => {
  const start = -90 + (i * 360) / ITP_SCRIPT_COOKIE_DAYS + GAP / 2
  const end = -90 + ((i + 1) * 360) / ITP_SCRIPT_COOKIE_DAYS - GAP / 2
  return `M ${point(start)} A ${R} ${R} 0 0 1 ${point(end)}`
})
</script>

<template>
  <svg viewBox="0 0 300 120" class="block h-auto w-full" aria-hidden="true" focusable="false" fill="none">
    <defs>
      <pattern id="art-cookie-grid" width="12" height="12" patternUnits="userSpaceOnUse">
        <circle cx="1" cy="1" r="0.8" class="fill-line-2" />
      </pattern>
      <radialGradient id="art-cookie-glow">
        <stop offset="0" style="stop-color: var(--color-warn)" stop-opacity="0.22" />
        <stop offset="1" style="stop-color: var(--color-warn)" stop-opacity="0" />
      </radialGradient>
    </defs>
    <rect width="300" height="120" fill="url(#art-cookie-glow)" />
    <rect width="300" height="120" fill="url(#art-cookie-grid)" />

    <!-- expiry ring: seven days, fading out as they pass -->
    <path
      v-for="(d, i) in days"
      :key="i"
      :d="d"
      class="stroke-signal"
      :stroke-opacity="1 - i * 0.12"
      stroke-width="4"
      stroke-linecap="round"
    />

    <!-- the cookie, with a bite -->
    <path d="M92.5 47A26 26 0 1 1 83 37.5A7 7 0 0 0 92.5 47Z" transform="translate(-12 0)" class="fill-warn/15 stroke-warn" stroke-width="1.6" stroke-linejoin="round" />
    <g class="fill-warn">
      <circle cx="61" cy="52" r="2.4" />
      <circle cx="74" cy="66" r="2.4" />
      <circle cx="58" cy="69" r="2" />
      <circle cx="77" cy="52" r="1.8" />
      <circle cx="66" cy="78" r="1.6" />
    </g>

    <!-- max age -->
    <text x="138" y="42" font-size="9.5" class="fill-muted font-mono">{{ t('art.cookieMaxAge') }}</text>
    <text x="137" y="70" font-size="24" font-weight="600" class="fill-fg font-display">{{ t('art.cookieDays', { days: ITP_SCRIPT_COOKIE_DAYS }) }}</text>
    <g transform="translate(138 84)">
      <rect v-for="i in 7" :key="i" :x="(i - 1) * 17" width="12" height="12" rx="2.5" class="fill-signal" :fill-opacity="1 - (i - 1) * 0.12" />
      <rect x="119" width="12" height="12" rx="2.5" class="fill-bad/10 stroke-bad" stroke-width="1.2" />
      <path d="M122.5 3.5l5 5M127.5 3.5l-5 5" class="stroke-bad" stroke-width="1.4" stroke-linecap="round" />
    </g>
  </svg>
</template>
