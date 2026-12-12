<script setup lang="ts">
const chips = [
  'Runs Google\'s official server-side GTM image',
  'GA4',
  'Meta CAPI',
  'TikTok Events',
  'Google Ads',
  'LinkedIn',
  'Any HTTP API',
]
</script>

<template>
  <section id="proof" aria-labelledby="proof-title" class="scroll-mt-20 border-t border-line py-8">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <h2 id="proof-title" class="sr-only">What Trackr runs and forwards to</h2>
      <ul class="mono flex flex-wrap gap-2 text-xs text-muted">
        <li v-for="chip in chips" :key="chip" class="rounded-full border border-line bg-ink-2 px-3 py-1.5">
          {{ chip }}
        </li>
      </ul>
    </div>
  </section>
</template>
