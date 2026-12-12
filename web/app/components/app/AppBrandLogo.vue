<!--
  The Trackr BD logo, from the raster files in public/brand (built by scripts/brand-assets.mjs).
  part:  full     the mark, the "TRACKR" wordmark and the "BD" badge (369x80 source)
         icon     the T + server mark alone (square)
         wordmark "TRACKR" + "BD" without the mark (314x48 source)
  tone:  navy     navy wordmark, for light backgrounds (the landing page)
         light    near-white wordmark, for dark backgrounds (the console sidebar, the auth brand panel)
         auto     follows the console theme: navy in theme-light, light in theme-dark
  `height` is the rendered height in CSS px; width and height attributes are set from it so nothing shifts.
-->
<script setup lang="ts">
const props = withDefaults(defineProps<{
  part?: 'full' | 'icon' | 'wordmark'
  tone?: 'navy' | 'light' | 'auto'
  height?: number
  eager?: boolean
  alt?: string
}>(), { part: 'full', tone: 'navy', height: 32, eager: false, alt: 'Trackr BD' })

const RATIO = { full: 369 / 80, icon: 1, wordmark: 314 / 48 } as const
const width = computed(() => Math.round(props.height * RATIO[props.part]))
const src = (light: boolean) => {
  if (props.part === 'icon') return props.height > 32 ? '/brand/icon-128.webp' : '/brand/icon-64.webp'
  const base = props.part === 'full' ? 'logo' : 'wordmark'
  return `/brand/${base}${light ? '-light' : ''}.png`
}
const common = computed(() => ({
  width: width.value,
  height: props.height,
  alt: props.alt,
  loading: props.eager ? 'eager' as const : 'lazy' as const,
  fetchpriority: props.eager ? 'high' as const : undefined,
  decoding: 'async' as const,
  draggable: false,
}))
</script>

<template>
  <img v-if="part === 'icon' || tone !== 'auto'" v-bind="common" :src="src(tone === 'light')" class="brand-logo">
  <!-- Both tones are in the DOM; CSS shows one. A display:none lazy image is never downloaded. -->
  <span v-else class="brand-logo inline-flex">
    <img v-bind="common" :src="src(false)" class="brand-tone-navy">
    <img v-bind="common" :src="src(true)" class="brand-tone-light">
  </span>
</template>

<style>
/* Unscoped on purpose: the tone switch keys off classes on <html>, and Vue's :global(a) b drops the b part.
   No display on .brand-logo itself, so callers' hidden / block / sm:block utilities still apply. */
.brand-logo { max-width: none; user-select: none; }
.brand-tone-light { display: none; }
html.console.theme-dark .brand-tone-navy { display: none; }
html.console.theme-dark .brand-tone-light { display: inline; }
</style>
