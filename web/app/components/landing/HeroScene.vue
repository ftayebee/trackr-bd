<script setup lang="ts">
/**
 * Hosts the WebGL scene over its SVG fallback. The fallback is server-rendered and shown
 * until the canvas reports its first frame; if WebGL is unavailable it simply stays.
 */
const state = ref<'pending' | 'live' | 'fallback'>('pending')

/**
 * three.js is ~500 KB of script that must be evaluated in one go, which would block the main
 * thread while the page is still becoming interactive. The SVG fallback is already a complete
 * hero, so the scene only starts once the visitor first interacts with the page.
 */
const start = ref(false)
onMounted(() => {
  const events = ['pointerdown', 'pointermove', 'keydown', 'scroll', 'touchstart'] as const
  const go = () => {
    start.value = true
    for (const e of events) window.removeEventListener(e, go)
  }
  for (const e of events) window.addEventListener(e, go, { passive: true })
  onBeforeUnmount(go)
})
</script>

<template>
  <div
    class="hero-scene relative"
    role="img"
    aria-label="Diagram: tracking hits from many browsers flow into one first-party server container on your own subdomain, which forwards them to GA4, Meta Conversions API, TikTok, Google Ads and other HTTP APIs."
  >
    <LandingSignalFallback
      class="absolute inset-0 transition-opacity duration-700 motion-reduce:transition-none"
      :class="state === 'live' ? 'opacity-0' : 'opacity-100'"
      :animate="state !== 'live'"
    />
    <!-- ClientOnly rather than a .client.vue file: with the latter, onMounted runs during
         hydration before the template refs exist, and the scene never starts. -->
    <ClientOnly>
      <LazyLandingSignalField
        v-if="start && state !== 'fallback'"
        hydrate-on-idle
        class="absolute inset-0 transition-opacity duration-1000 motion-reduce:transition-none"
        :class="state === 'live' ? 'opacity-100' : 'opacity-0'"
        @ready="state = 'live'"
        @unavailable="state = 'fallback'"
      />
    </ClientOnly>
  </div>
</template>

<style scoped>
/* Feather the band into the page so the canvas has no hard edges. */
.hero-scene {
  -webkit-mask-image: linear-gradient(to bottom, transparent 0, #000 12%, #000 86%, transparent 100%),
    linear-gradient(to right, transparent 0, #000 4%, #000 96%, transparent 100%);
  -webkit-mask-composite: source-in;
  mask-image: linear-gradient(to bottom, transparent 0, #000 12%, #000 86%, transparent 100%),
    linear-gradient(to right, transparent 0, #000 4%, #000 96%, transparent 100%);
  mask-composite: intersect;
}
</style>
