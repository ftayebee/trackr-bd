<script setup lang="ts">
import type { MarqueeLogo } from '~/data/landing/logos'

/**
 * One row of brand logos scrolling sideways forever, in pure CSS (no JS, so it is safe in a never-hydrated section).
 * The list is drawn twice and the track moves by half its width, so the loop has no seam; the copy is hidden from
 * screen readers. Hover pauses it; with reduced motion it stands still and wraps instead.
 */
withDefaults(defineProps<{ logos: MarqueeLogo[], reverse?: boolean, label: string, duration?: number }>(), { reverse: false, duration: 45 })
</script>

<template>
  <div class="marquee group relative overflow-hidden" data-testid="logo-marquee">
    <div
      class="marquee-track flex w-max motion-reduce:w-full"
      :style="{ '--marquee-duration': `${duration}s`, animationDirection: reverse ? 'reverse' : undefined }"
    >
      <ul v-for="copy in 2" :key="copy" :aria-label="copy === 1 ? label : undefined" :aria-hidden="copy === 2 ? 'true' : undefined"
          class="flex shrink-0 items-center gap-x-10 pr-10 motion-reduce:flex-wrap motion-reduce:justify-center motion-reduce:gap-y-4 motion-reduce:pr-0 sm:gap-x-14 sm:pr-14"
          :class="copy === 2 ? 'motion-reduce:hidden' : 'motion-reduce:w-full'">
        <li v-for="logo in logos" :key="logo.name" class="flex shrink-0 items-center gap-2.5 text-muted transition-colors duration-200 hover:text-fg">
          <svg v-if="logo.icon" viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true" class="shrink-0"><path :d="logo.icon.path" /></svg>
          <span class="whitespace-nowrap font-display text-[15px] font-semibold tracking-[-0.01em]">{{ logo.name }}</span>
        </li>
      </ul>
    </div>
  </div>
</template>
