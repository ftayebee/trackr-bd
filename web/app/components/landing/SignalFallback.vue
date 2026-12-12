<script setup lang="ts">
/**
 * Static SVG version of the hero scene. Server-rendered, so the hero is never an empty box:
 * it shows before the WebGL canvas is ready and stays if WebGL is unavailable.
 * Dashes drift along the paths with CSS only, and stop for prefers-reduced-motion.
 * Colours come from the landing tokens: green hits in, navy lanes out, a lime glow at the server.
 */
import { HERO_RECORD, SCENE_VENDORS } from '~/data/landing/hero'

withDefaults(defineProps<{ animate?: boolean, paused?: boolean }>(), { animate: true, paused: false })

const { t } = useI18n()
const SERVER = { x: 500, y: 215 }
const sourceYs = [52, 88, 124, 160, 196, 232, 268, 304, 340, 376]
const vendors = SCENE_VENDORS.map((name, i) => ({ name: name ?? t('hero.scene.otherApi'), y: 85 + i * 65 }))
const SRC_X = 78
const VENDOR_X = 846

const inbound = sourceYs.map(y => `M ${SRC_X + 16} ${y} C 260 ${y}, 300 ${SERVER.y}, ${SERVER.x - 58} ${SERVER.y}`)
const outbound = vendors.map(v => `M ${SERVER.x + 58} ${SERVER.y} C 690 ${SERVER.y}, 700 ${v.y}, ${VENDOR_X - 12} ${v.y}`)
</script>

<template>
  <svg
    class="signal-fallback h-full w-full"
    :class="{ 'is-animated': animate, 'is-paused': paused }"
    viewBox="0 0 1000 430"
    preserveAspectRatio="xMidYMid meet"
    aria-hidden="true"
    focusable="false"
  >
    <defs>
      <radialGradient id="sf-core" cx="50%" cy="50%" r="50%">
        <stop offset="0%" style="stop-color: var(--color-surface)" stop-opacity="1" />
        <stop offset="24%" style="stop-color: var(--color-accent)" stop-opacity="0.75" />
        <stop offset="58%" style="stop-color: var(--color-accent)" stop-opacity="0.22" />
        <stop offset="100%" style="stop-color: var(--color-accent)" stop-opacity="0" />
      </radialGradient>
    </defs>

    <!-- inbound: green, loose (a lime track, leaf-green hits) -->
    <g fill="none" stroke-linecap="round">
      <path v-for="(d, i) in inbound" :key="`ib${i}`" :d="d" class="stroke-accent" stroke-opacity="0.6" stroke-width="1.2" />
      <path
        v-for="(d, i) in inbound"
        :key="`if${i}`"
        :d="d"
        class="flow flow-in stroke-signal"
        :style="{ animationDelay: `${-i * 0.37}s` }"
        stroke-opacity="0.9"
        stroke-width="2.4"
      />
    </g>

    <!-- outbound: navy, clean lanes -->
    <g fill="none" stroke-linecap="round">
      <path v-for="(d, i) in outbound" :key="`ob${i}`" :d="d" class="stroke-server" stroke-opacity="0.18" stroke-width="1.2" />
      <path
        v-for="(d, i) in outbound"
        :key="`of${i}`"
        :d="d"
        class="flow flow-out stroke-server"
        :style="{ animationDelay: `${-i * 0.21}s` }"
        stroke-opacity="0.9"
        stroke-width="2.4"
      />
    </g>

    <!-- browsers -->
    <g v-for="(y, i) in sourceYs" :key="`s${i}`" :transform="`translate(${SRC_X - 16} ${y - 11})`">
      <rect width="32" height="22" rx="3" class="fill-surface stroke-signal" stroke-opacity="0.6" />
      <line x1="0" y1="6.5" x2="32" y2="6.5" class="stroke-signal" stroke-opacity="0.4" />
      <circle cx="4" cy="3.3" r="1.2" class="fill-signal" fill-opacity="0.8" />
    </g>
    <text :x="SRC_X" y="412" text-anchor="middle" class="sf-label fill-signal">{{ t('hero.scene.browsers') }}</text>

    <!-- server -->
    <circle :cx="SERVER.x" :cy="SERVER.y" r="92" fill="url(#sf-core)" />
    <circle :cx="SERVER.x" :cy="SERVER.y" r="46" fill="none" class="ring stroke-server" stroke-opacity="0.55" stroke-dasharray="4 5" />
    <circle :cx="SERVER.x" :cy="SERVER.y" r="66" fill="none" class="ring ring-rev stroke-signal" stroke-opacity="0.35" stroke-dasharray="28 14" />
    <text :x="SERVER.x" :y="SERVER.y + 112" text-anchor="middle" class="sf-label fill-fg">{{ HERO_RECORD.host }}</text>
    <text :x="SERVER.x" :y="SERVER.y + 130" text-anchor="middle" class="sf-label sf-label--sm fill-muted">{{ t('hero.scene.container') }}</text>

    <!-- vendors -->
    <g v-for="v in vendors" :key="v.name">
      <rect :x="VENDOR_X - 10" :y="v.y - 10" width="20" height="20" rx="2" class="fill-surface stroke-server" stroke-opacity="0.7" />
      <circle :cx="VENDOR_X" :cy="v.y" r="3" class="fill-server" />
      <text :x="VENDOR_X + 22" :y="v.y + 5" class="sf-label fill-fg">{{ v.name }}</text>
    </g>
  </svg>
</template>

<style scoped>
.sf-label {
  font-family: var(--font-mono);
  font-size: 14px;
  letter-spacing: 0.02em;
}
.sf-label--sm { font-size: 12px; }
.flow {
  stroke-dasharray: 3 26;
}
.ring { transform-box: fill-box; transform-origin: center; }

@media (prefers-reduced-motion: no-preference) {
  .is-animated .flow-in { animation: sf-flow 2.4s linear infinite; }
  .is-animated .flow-out { animation: sf-flow 1.6s linear infinite; }
  .is-animated .ring { animation: sf-spin 24s linear infinite; }
  .is-animated .ring-rev { animation-direction: reverse; animation-duration: 40s; }
  .is-paused .flow, .is-paused .ring { animation-play-state: paused; }
}
@keyframes sf-flow {
  to { stroke-dashoffset: -29; }
}
@keyframes sf-spin {
  to { transform: rotate(360deg); }
}
</style>
