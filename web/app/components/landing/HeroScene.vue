<script setup lang="ts">
/**
 * Hosts the WebGL scene over its SVG fallback. The fallback is server-rendered and shown
 * until the canvas reports its first frame; if WebGL is unavailable it simply stays.
 */
const state = ref<'pending' | 'live' | 'fallback'>('pending')
</script>

<template>
  <div
    class="hero-scene relative"
    role="img"
    aria-label="Diagram: tracking hits from many browsers flow into one first-party server container on your own subdomain, which forwards them to GA4, Meta Conversions API, TikTok, Google Ads and other HTTP APIs."
  >
    <LandingSignalFallback
      class="absolute inset-0 transition-opacity duration-700"
      :class="state === 'live' ? 'opacity-0' : 'opacity-100'"
      :animate="state !== 'live'"
    />
    <!-- ClientOnly rather than a .client.vue file: with the latter, onMounted runs during
         hydration before the template refs exist, and the scene never starts. -->
    <ClientOnly>
      <LandingSignalField
        v-if="state !== 'fallback'"
        class="absolute inset-0 transition-opacity duration-1000"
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
